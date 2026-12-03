import React, { useState } from 'react';
import {
  Building2,
  ClipboardCheck,
  BadgeCheck,
  Wallet,
  Clock,
  ShieldAlert,
  BarChart3,
  Table as TableIcon,
} from 'lucide-react';
import {
  ResponsiveContainer,
  AreaChart,
  Area,
  XAxis,
  YAxis,
  CartesianGrid,
  Tooltip,
  BarChart,
  Bar,
} from 'recharts';
import { MOCK_SA_DASHBOARD } from './superAdminMockData';

export const SuperAdminDashboard: React.FC<{ analyticsOnly?: boolean }> = ({ analyticsOnly = false }) => {
  const [viewMode, setViewMode] = useState<'chart' | 'table'>('chart');
  const kpis = MOCK_SA_DASHBOARD.kpis;
  const revenueSeries = MOCK_SA_DASHBOARD.monthly_revenue;

  const extraPendingPayments = (() => {
    try {
      const submitted: any[] = JSON.parse(localStorage.getItem('erp_submitted_payments') || '[]');
      return submitted.filter((p) => (p.status || 'pending') === 'pending').length;
    } catch {
      return 0;
    }
  })();

  const cards = [
    { label: 'Total Institutions', value: kpis.total_institutions, icon: Building2, color: 'text-blue-600 bg-blue-50' },
    { label: 'Pending Applications', value: kpis.pending_applications, icon: ClipboardCheck, color: 'text-amber-600 bg-amber-50' },
    { label: 'Active Subscriptions', value: kpis.active_subscriptions, icon: BadgeCheck, color: 'text-emerald-600 bg-emerald-50' },
    { label: '7-Day Trial Active', value: kpis.trial_subscriptions, icon: Clock, color: 'text-violet-600 bg-violet-50' },
    { label: 'Pending Payments', value: kpis.pending_payments + extraPendingPayments, icon: ShieldAlert, color: 'text-rose-600 bg-rose-50' },
    { label: 'Verified Revenue (PKR)', value: `Rs. ${kpis.total_revenue_pkr.toLocaleString()}`, icon: Wallet, color: 'text-cyan-600 bg-cyan-50' },
  ];

  return (
    <div className="space-y-6">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 className="font-display text-2xl font-bold text-slate-900">
            {analyticsOnly ? 'Revenue & Growth Analytics' : 'Super Admin Overview'}
          </h1>
          <p className="text-sm text-slate-500">
            Real-time SaaS platform metrics, PKR revenue, and subscription lifecycle status.
          </p>
        </div>

        <div className="inline-flex rounded-xl border border-slate-200 bg-white p-1 shadow-sm">
          <button
            type="button"
            onClick={() => setViewMode('chart')}
            className={`inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition ${
              viewMode === 'chart' ? 'bg-blue-600 text-white' : 'text-slate-600 hover:bg-slate-50'
            }`}
          >
            <BarChart3 className="h-3.5 w-3.5" /> Chart View
          </button>
          <button
            type="button"
            onClick={() => setViewMode('table')}
            className={`inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition ${
              viewMode === 'table' ? 'bg-blue-600 text-white' : 'text-slate-600 hover:bg-slate-50'
            }`}
          >
            <TableIcon className="h-3.5 w-3.5" /> Table View
          </button>
        </div>
      </div>

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
        {cards.map((c) => {
          const Icon = c.icon;
          return (
            <div key={c.label} className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm flex items-center justify-between">
              <div>
                <p className="text-xs font-medium text-slate-500">{c.label}</p>
                <p className="mt-1 font-display text-2xl font-bold text-slate-900">{c.value}</p>
              </div>
              <div className={`flex h-11 w-11 items-center justify-center rounded-xl ${c.color}`}>
                <Icon className="h-5 w-5" />
              </div>
            </div>
          );
        })}
      </div>

      {viewMode === 'chart' ? (
        <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
          <div className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 className="font-display text-base font-bold text-slate-900">Monthly Verified Revenue (PKR)</h2>
            <div className="mt-4 h-64">
              <ResponsiveContainer width="100%" height="100%">
                <AreaChart data={revenueSeries}>
                  <CartesianGrid strokeDasharray="3 3" stroke="#E2E8F0" />
                  <XAxis dataKey="month" tick={{ fontSize: 12 }} />
                  <YAxis tick={{ fontSize: 12 }} />
                  <Tooltip />
                  <Area type="monotone" dataKey="revenue_pkr" stroke="#2563EB" fill="#DBEAFE" strokeWidth={2} />
                </AreaChart>
              </ResponsiveContainer>
            </div>
          </div>

          <div className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 className="font-display text-base font-bold text-slate-900">Verified Payments Count</h2>
            <div className="mt-4 h-64">
              <ResponsiveContainer width="100%" height="100%">
                <BarChart data={revenueSeries}>
                  <CartesianGrid strokeDasharray="3 3" stroke="#E2E8F0" />
                  <XAxis dataKey="month" tick={{ fontSize: 12 }} />
                  <YAxis tick={{ fontSize: 12 }} />
                  <Tooltip />
                  <Bar dataKey="payments_count" fill="#6D28D9" radius={[6, 6, 0, 0]} />
                </BarChart>
              </ResponsiveContainer>
            </div>
          </div>
        </div>
      ) : (
        <div className="rounded-2xl border border-slate-200 bg-white overflow-hidden shadow-sm">
          <table className="w-full text-left text-sm">
            <thead className="bg-slate-50 text-xs font-semibold uppercase text-slate-500">
              <tr>
                <th className="px-4 py-3">Month</th>
                <th className="px-4 py-3">Verified Revenue (PKR)</th>
                <th className="px-4 py-3">Payments Count</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {revenueSeries.map((r) => (
                <tr key={r.month}>
                  <td className="px-4 py-3 font-medium text-slate-800">{r.month}</td>
                  <td className="px-4 py-3 text-slate-700">Rs. {r.revenue_pkr.toLocaleString()}</td>
                  <td className="px-4 py-3 text-slate-700">{r.payments_count}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </div>
  );
};
