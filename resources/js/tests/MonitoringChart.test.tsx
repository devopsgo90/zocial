import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';

import TimeSeriesChart from '@/console/Components/TimeSeriesChart';

describe('TimeSeriesChart (TASK-216)', () => {
    it('renders an area series from real values', () => {
        render(
            <TimeSeriesChart
                data={[
                    { bucket: '00:00', online: 3 },
                    { bucket: '00:01', online: 5 },
                ]}
                series={[{ key: 'online', label: 'Online', color: '#7c3aed', area: true }]}
                responsive={false}
                ariaLabel="Online users"
            />,
        );

        expect(screen.getByRole('img', { name: 'Online users' })).toBeInTheDocument();
        expect(document.querySelector('svg')).not.toBeNull();
        expect(document.querySelectorAll('path').length).toBeGreaterThan(0);
    });

    it('renders gaps (null values) without collapsing the chart', () => {
        render(
            <TimeSeriesChart
                data={[
                    { bucket: '00:00', online: 3 },
                    { bucket: '00:01', online: null },
                    { bucket: '00:02', online: 4 },
                ]}
                series={[{ key: 'online', label: 'Online', color: '#7c3aed' }]}
                responsive={false}
                ariaLabel="Online users"
            />,
        );

        expect(document.querySelector('svg')).not.toBeNull();
    });

    it('renders a multi-series chart with legend entries', () => {
        render(
            <TimeSeriesChart
                data={[
                    { bucket: '00:00', comments: 2, shares: 1 },
                    { bucket: '00:01', comments: null, shares: 3 },
                ]}
                series={[
                    { key: 'comments', label: 'Comments', color: '#0891b2' },
                    { key: 'shares', label: 'Shares', color: '#d97706' },
                ]}
                responsive={false}
                ariaLabel="Comments and shares"
            />,
        );

        expect(screen.getByText('Comments')).toBeInTheDocument();
        expect(screen.getByText('Shares')).toBeInTheDocument();
        expect(document.querySelector('svg')).not.toBeNull();
    });

    it('shows an empty state when every value is null', () => {
        render(
            <TimeSeriesChart
                data={[{ bucket: '00:00', online: null }]}
                series={[{ key: 'online', label: 'Online', color: '#7c3aed' }]}
                responsive={false}
                ariaLabel="Online users"
            />,
        );

        expect(screen.getByText('No data for this range.')).toBeInTheDocument();
    });
});