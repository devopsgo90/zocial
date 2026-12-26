export type ServedAd = {
    id: number;
    title: string;
    description: string | null;
    format: 'banner' | 'video';
    placement: string;
    destination_url: string;
    width: number | null;
    height: number | null;
    duration_seconds: number | null;
    starts_at: string | null;
    ends_at: string | null;
    media_url: string;
    click_url: string;
    impression_url: string;
};
