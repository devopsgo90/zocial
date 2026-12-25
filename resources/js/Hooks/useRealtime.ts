import { useToast } from '@/Components/UI/Toast';
import { jsonRequest } from '@/Utils/api';
import { useEffect, useRef, useState } from 'react';

export interface Counters {
    notifications: number;
    messages: number;
}

const POLL_MS = 30_000;

function soundEnabled(): boolean {
    return localStorage.getItem('zocial.sound') !== 'off';
}

function beep() {
    try {
        const ctx = new AudioContext();
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.frequency.value = 880;
        osc.type = 'sine';
        gain.gain.setValueAtTime(0.06, ctx.currentTime);
        gain.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + 0.35);
        osc.connect(gain).connect(ctx.destination);
        osc.start();
        osc.stop(ctx.currentTime + 0.36);
        osc.onended = () => ctx.close();
    } catch {
        /* audio unavailable */
    }
}

/**
 * TASK-129/131/132 — transport-abstracted realtime (docs/realtime-strategy.md):
 * polls /notifications/count, toasts + optional sound + browser Notification on
 * new items, and refreshes on tab focus. Swapping to Reverb later means
 * replacing this file's poll with an Echo subscription.
 */
export default function useRealtime(initial: Counters): Counters {
    const toast = useToast();
    const [counts, setCounts] = useState<Counters>(initial);
    const prev = useRef<Counters>(initial);
    const mounted = useRef(false);

    useEffect(() => {
        prev.current = initial;
        setCounts(initial);
    }, [initial.notifications, initial.messages]); // eslint-disable-line react-hooks/exhaustive-deps

    useEffect(() => {
        let stopped = false;

        async function tick() {
            try {
                const c = await jsonRequest<Counters>('/notifications/count');
                if (stopped) return;
                if (!mounted.current) {
                    mounted.current = true;
                    prev.current = c;
                    setCounts(c);
                    return;
                }
                if (c.notifications > prev.current.notifications) {
                    const fresh = c.notifications - prev.current.notifications;
                    toast.push('info', `${fresh} new notification${fresh === 1 ? '' : 's'}`);
                    if (soundEnabled()) beep();
                    if (document.hidden && 'Notification' in window && Notification.permission === 'granted') {
                        new Notification('Zocial', { body: `You have ${fresh} new notification${fresh === 1 ? '' : 's'}.` });
                    }
                }
                prev.current = c;
                setCounts(c);
            } catch {
                /* offline / expired session — next tick retries */
            }
        }

        tick();
        const id = setInterval(tick, POLL_MS);
        const onVisible = () => document.visibilityState === 'visible' && tick();
        document.addEventListener('visibilitychange', onVisible);

        return () => {
            stopped = true;
            clearInterval(id);
            document.removeEventListener('visibilitychange', onVisible);
        };
    }, [toast]);

    return counts;
}
