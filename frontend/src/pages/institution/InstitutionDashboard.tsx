import React, { useState } from 'react';
import { Link } from 'react-router-dom';
import { Users, GitBranch, Wallet, UserPlus, BarChart3, Table as TableIcon } from 'lucide-react';
import { ResponsiveContainer, BarChart, Bar, XAxis, YAxis, CartesianGrid, Tooltip } from 'recharts';
import { useTenantWorkspace } from './InstitutionLayout';
import { INITIAL_STUDENTS } from './institutionMockData';

const CHART_DATA = [
  { branch: 'Main Campus', students: 420, monthly_pkr: 1680000 },
  { branch: 'Johar Town', students: 215, monthly_pkr: 985000 },
];

export const InstitutionDashboard: React.FC = () => {
  const { slug, branches, activeBranchId, daysRemaining, subscriptionStatus } = useTenantWorkspace();
  const [viewMode, setViewMode] = useState<'chart' | 'table'>('chart');

  const scopedStudents =
    activeBranchId === 'all' ? INITIAL_STUDENTS : INITIAL_STUDENTS.filter((s) => s.branch_id === activeBranchId);
  const expectedMonthly = scopedStudents.reduce((sum, s) => sum + s.monthly_fee_pkr, 0);

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="font-display text-2xl font-bold text-slate-900">Institution Dashboard</h1>
          <p className="text-sm text-slate-500">
            Workspace: <span className="font-semibold text-blue-600">/app/{slug}</span> •{' '}
            {subscriptionStatus.toUpperCase()} ({daysRemaining} days left)
          </p>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <div className="inline-flex rounded-xl border border-slate-200 bg-white p-1">
            <button
              type="button"
              onClick={() => setViewMode('chart')}
              className={`inline-flex items-center gap-1 rounded-lg px-3 py-1.5 text-xs font-semibold ${
                viewMode === 'chart' ? 'bg-blue-600 text-white' : 'text-slate-600'
              }`}
            >
              <BarChart3 className="h-3.5 w-3.5" /> Chart
            </button>
            <button
              type="button"
              onClick={() => setViewMode('table')}
              className={`inline-flex items-center gap-1 rounded-lg px-3 py-1.5 text-xs font-semibold ${
                viewMode === 'table' ? 'bg-blue-600 text-white' : 'text-slate-600'
              }`}
            >
              <TableIcon className="h-3.5 w-3.5" /> Table
            </button>
          </div>
          <Link
            to={`/app/${slug}/students/register`}
            className="inline-flex items-center gap-1.5 rounded-xl bg-gradient-to-r from-blue-600 to-violet-600 px-4 py-2 text-xs font-semibold text-white shadow-sm"
          >
            <UserPlus className="h-4 w-4" /> New Admission
          </Link>
        </div>
      </div>

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm flex items-center justify-between">
          <div>
            <p className="text-xs font-medium text-slate-500">Scoped Students</p>
            <p className="mt-1 font-display text-2xl font-bold text-slate-900">{scopedStudents.length}</p>
          </div>
          <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-blue-50 text-blue-600">
            <Users className="h-5 w-5" />
          </div>
        </div>
        <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm flex items-center justify-between">
          <div>
            <p className="text-xs font-medium text-slate-500">Active Branches</p>
            <p className="mt-1 font-display text-2xl font-bold text-slate-900">{branches.filter((b) => b.status === 'active').length}</p>
          </div>
          <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-violet-50 text-violet-600">
            <GitBranch className="h-5 w-5" />
          </div>
        </div>
        <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm flex items-center justify-between">
          <div>
            <p className="text-xs font-medium text-slate-500">Monthly Fee Base (PKR)</p>
            <p className="mt-1 font-display text-2xl font-bold text-emerald-600">Rs. {expectedMonthly.toLocaleString()}</p>
          </div>
          <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600">
            <Wallet className="h-5 w-5" />
          </div>
        </div>
      </div>

      <div className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <h2 className="font-display text-base font-bold text-slate-900">Branch-Wise Student &amp; Fee Overview</h2>
        {viewMode === 'chart' ? (
          <div className="mt-4 h-64">
            <ResponsiveContainer width="100%" height="100%">
              <BarChart data={CHART_DATA}>
                <CartesianGrid strokeDasharray="3 3" stroke="#E2E8F0" />
                <XAxis dataKey="branch" tick={{ fontSize: 12 }} />
                <YAxis tick={{ fontSize: 12 }} />
                <Tooltip />
                <Bar dataKey="students" fill="#2563EB" radius={[6, 6, 0, 0]} />
              </BarChart>
            </ResponsiveContainer>
          </div>
        ) : (
          <table className="mt-4 w-full text-left text-sm">
            <thead className="bg-slate-50 text-xs font-semibold uppercase text-slate-500">
              <tr>
                <th className="px-4 py-2.5">Branch</th>
                <th className="px-4 py-2.5">Students</th>
                <th className="px-4 py-2.5">Monthly Fee Base (PKR)</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {CHART_DATA.map((r) => (
                <tr key={r.branch}>
                  <td className="px-4 py-2.5 font-medium">{r.branch}</td>
                  <td className="px-4 py-2.5">{r.students}</td>
                  <td className="px-4 py-2.5">Rs. {r.monthly_pkr.toLocaleString()}</td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </div>
    </div>
  );
};
