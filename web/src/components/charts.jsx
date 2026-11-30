import { useState } from 'react';
import {
  ArcElement,
  BarElement,
  CategoryScale,
  Chart as ChartJS,
  Filler,
  Legend,
  LinearScale,
  LineElement,
  PointElement,
  Tooltip,
} from 'chart.js';
import { Bar, Doughnut, Line } from 'react-chartjs-2';
import { ChartColumn, Table2 } from 'lucide-react';
import { byFormat, compactMoney, number } from '../lib/format';
import { Card, DataTable, EmptyState, IconButton } from './ui';

ChartJS.register(ArcElement, BarElement, CategoryScale, Filler, Legend, LinearScale, LineElement, PointElement, Tooltip);

/**
 * Categorical colours in a fixed order, validated for colour-vision
 * deficiency and contrast against the card surface (#12151e).
 */
export const SERIES = ['#3987e5', '#d95926', '#199e70', '#c98500', '#d55181', '#0ca30c', '#9085e9', '#e66767'];
const SURFACE = '#12151e';
const GRID = '#232838';
const OTHER = '#6b7287';

ChartJS.defaults.color = '#9aa1b5';
ChartJS.defaults.font.family = "'Inter Variable', system-ui, sans-serif";
ChartJS.defaults.font.size = 11;

const tooltip = (format) => ({
  backgroundColor: '#191d29',
  borderColor: '#343a4e',
  borderWidth: 1,
  titleColor: '#eef0f6',
  bodyColor: '#eef0f6',
  padding: 10,
  boxPadding: 4,
  usePointStyle: true,
  callbacks: {
    label: (item) => {
      if (item.raw === null || item.raw === undefined) return null;
      const name = item.chart.config.type === 'doughnut' ? item.label : item.dataset.label;
      return ` ${name}: ${byFormat(item.raw, format)}`;
    },
  },
});

const legend = (show) => ({
  display: show,
  position: 'top',
  align: 'end',
  labels: { boxWidth: 10, boxHeight: 10, usePointStyle: true, padding: 14 },
});

const valueAxis = (format, stacked) => ({
  beginAtZero: true,
  stacked,
  grid: { color: GRID },
  border: { display: false },
  ticks: { maxTicksLimit: 6, callback: (v) => (format === 'money' ? compactMoney(v) : number(v, 1)) },
});

const labelAxis = (stacked) => ({
  stacked,
  grid: { display: false },
  border: { color: '#343a4e' },
  ticks: {
    maxRotation: 0,
    autoSkip: true,
    autoSkipPadding: 14,
    callback(value) {
      const label = this.getLabelForValue(value);
      return label.length > 22 ? `${label.slice(0, 21)}…` : label;
    },
  },
});

export function LineChart({ labels, datasets, format = 'number', fill }) {
  return (
    <Line
      data={{
        labels,
        datasets: datasets.map((d, i) => {
          const color = d.color || SERIES[i];
          return {
            borderColor: color,
            backgroundColor: `${color}1a`,
            fill: fill && i === 0 ? 'origin' : false,
            borderWidth: 2,
            borderDash: d.dashed ? [6, 5] : undefined,
            pointRadius: labels.length === 1 ? 4 : 0,
            pointHoverRadius: 5,
            pointBackgroundColor: color,
            pointBorderColor: SURFACE,
            pointBorderWidth: 2,
            tension: 0.25,
            cubicInterpolationMode: 'monotone',
            spanGaps: false,
            ...d,
          };
        }),
      }}
      options={{
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: { legend: legend(datasets.length > 1), tooltip: tooltip(format) },
        scales: { x: labelAxis(false), y: valueAxis(format, false) },
      }}
    />
  );
}

export function BarChart({ labels, datasets, format = 'number', stacked = false, horizontal = false }) {
  const category = labelAxis(stacked);
  const values = valueAxis(format, stacked);
  if (horizontal) {
    category.ticks.autoSkip = false;
  }

  return (
    <Bar
      data={{
        labels,
        datasets: datasets.map((d, i) => ({
          backgroundColor: SERIES[i],
          hoverBackgroundColor: SERIES[i],
          borderRadius: stacked ? 0 : 4,
          borderColor: SURFACE,
          borderWidth: stacked ? { top: 2 } : 0,
          maxBarThickness: 24,
          categoryPercentage: 0.8,
          ...d,
        })),
      }}
      options={{
        maintainAspectRatio: false,
        indexAxis: horizontal ? 'y' : 'x',
        interaction: { mode: 'index', intersect: false, axis: horizontal ? 'y' : 'x' },
        plugins: { legend: legend(datasets.length > 1), tooltip: tooltip(format) },
        scales: horizontal ? { x: values, y: category } : { x: category, y: values },
      }}
    />
  );
}

export function DoughnutChart({ labels, data, format = 'number' }) {
  // A ninth category is folded into "Other" instead of inventing a colour.
  const fold = labels.length > SERIES.length;
  const names = fold ? [...labels.slice(0, 7), 'Other'] : labels;
  const values = fold ? [...data.slice(0, 7), data.slice(7).reduce((a, b) => a + Number(b), 0)] : data;

  return (
    <Doughnut
      data={{
        labels: names,
        datasets: [
          {
            data: values,
            backgroundColor: names.map((n, i) => (fold && i === 7 ? OTHER : SERIES[i])),
            borderColor: SURFACE,
            borderWidth: 2,
          },
        ],
      }}
      options={{
        maintainAspectRatio: false,
        cutout: '64%',
        plugins: { legend: { ...legend(true), position: 'right', align: 'center' }, tooltip: tooltip(format) },
      }}
    />
  );
}

/** A chart in a card with a table view of the same numbers. */
export function ChartCard({ title, subtitle, labels, datasets, format = 'number', height = 280, className, actions, empty, children }) {
  const [asTable, setAsTable] = useState(false);
  const hasData = datasets.some((d) => d.data.some((v) => Number(v) > 0));

  const columns = [
    { key: 'label', label: 'Item' },
    ...datasets.map((d, i) => ({ key: `s${i}`, label: d.label, align: 'right', render: (r) => byFormat(r[`s${i}`], format) })),
  ];
  const rows = labels.map((label, index) => ({
    id: index,
    label,
    ...Object.fromEntries(datasets.map((d, i) => [`s${i}`, d.data[index]])),
  }));

  return (
    <Card
      title={title}
      subtitle={subtitle}
      className={className}
      actions={
        <div className="flex items-center gap-2">
          {actions}
          <IconButton icon={asTable ? ChartColumn : Table2} label={asTable ? 'Show chart' : 'Show as table'} onClick={() => setAsTable(!asTable)} />
        </div>
      }
    >
      {!hasData ? (
        <EmptyState title="No data to chart" message={empty || 'There is no activity in this period.'} />
      ) : asTable ? (
        <div className="overflow-y-auto" style={{ maxHeight: height }}>
          <DataTable columns={columns} rows={rows} />
        </div>
      ) : (
        <div style={{ height }} className="relative">
          {children}
        </div>
      )}
    </Card>
  );
}
