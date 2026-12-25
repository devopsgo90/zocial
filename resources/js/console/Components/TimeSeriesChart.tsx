import { cloneElement, type ReactElement } from 'react';
import {
    Area,
    AreaChart,
    CartesianGrid,
    Legend,
    Line,
    LineChart,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';

export type ChartSeries = {
    key: string;
    label: string;
    color: string;
    area?: boolean;
};

export type ChartDatum = {
    bucket: string;
    [key: string]: number | string | null | undefined;
};

export type TimeSeriesChartProps = {
    data: ChartDatum[];
    series: ChartSeries[];
    height?: number;
    /** false renders a fixed 760px canvas — used by Vitest/jsdom, where
     *  ResponsiveContainer has no layout to measure. */
    responsive?: boolean;
    ariaLabel: string;
};

const TICK = { fontSize: 11, fill: '#64748b' };

export default function TimeSeriesChart({
    data,
    series,
    height = 280,
    responsive = true,
    ariaLabel,
}: TimeSeriesChartProps) {
    const empty = data.length === 0 || data.every((datum) => series.every((item) => datum[item.key] == null));

    if (empty) {
        return (
            <div className="flex h-56 items-center justify-center rounded-lg border border-dashed border-line text-sm text-ink-soft">
                No data for this range.
            </div>
        );
    }

    const children = (
        <>
            <CartesianGrid strokeDasharray="3 3" stroke="#e5e7eb" />
            <XAxis dataKey="bucket" tick={TICK} tickLine={false} axisLine={{ stroke: '#e5e7eb' }} minTickGap={24} />
            <YAxis allowDecimals={false} tick={TICK} tickLine={false} axisLine={{ stroke: '#e5e7eb' }} width={44} />
            <Tooltip />
            {series.length > 1 && <Legend />}
            {series.map((item) =>
                item.area ? (
                    <Area
                        key={item.key}
                        type="monotone"
                        dataKey={item.key}
                        name={item.label}
                        stroke={item.color}
                        fill={item.color}
                        fillOpacity={0.15}
                        strokeWidth={2}
                        connectNulls={false}
                    />
                ) : (
                    <Line
                        key={item.key}
                        type="monotone"
                        dataKey={item.key}
                        name={item.label}
                        stroke={item.color}
                        strokeWidth={2}
                        dot={false}
                        activeDot={{ r: 3 }}
                        connectNulls={false}
                    />
                ),
            )}
        </>
    );

    const allArea = series.every((item) => item.area);

    const chart = allArea ? (
        <AreaChart data={data} margin={{ top: 8, right: 16, left: 0, bottom: 0 }}>
            {children}
        </AreaChart>
    ) : (
        <LineChart data={data} margin={{ top: 8, right: 16, left: 0, bottom: 0 }}>
            {children}
        </LineChart>
    );

    return (
        <div role="img" aria-label={ariaLabel} className="w-full">
            {responsive ? (
                <ResponsiveContainer width="100%" height={height}>
                    {chart as ReactElement}
                </ResponsiveContainer>
            ) : (
                <div style={{ width: 760, height }}>
                    {cloneElement(chart as ReactElement<{ width?: number; height?: number }>, { width: 760, height })}
                </div>
            )}
        </div>
    );
}