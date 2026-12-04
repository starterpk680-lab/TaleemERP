import React, { useState } from 'react';
import { CheckCircle2, Save } from 'lucide-react';
import { useTenantWorkspace } from './InstitutionLayout';
import { INITIAL_EMPLOYEES, INITIAL_STUDENTS } from './institutionMockData';
import { useToast } from '../../context/ToastContext';
import { useLiveModuleState } from '../../hooks/useLiveModuleState';

type AttStatus = 'present' | 'absent' | 'late' | 'half_day' | 'leave';

export const AttendancePage: React.FC = () => {
  const { slug, activeBranchId } = useTenantWorkspace();
  const { showToast } = useToast();
  const [mode, setMode] = useState<'student' | 'employee' | 'leaves'>('student');
  const [date, setDate] = useState(new Date().toISOString().slice(0, 10));
  const [statuses, setStatuses] = useLiveModuleState<Record<string, AttStatus>>(`tenant:${slug}`, `attendance_${date}`, {});
  const [leaves, setLeaves] = useLiveModuleState(`tenant:${slug}`, 'leaves', [
    { id: 1, name: 'Prof. Kamran Siddiqui', type: 'employee', dates: '2026-12-04 to 2026-12-05', reason: 'Family Event', status: 'pending' },
    { id: 2, name: 'Zainab Fatima', type: 'student', dates: '2026-12-03', reason: 'Medical Checkup', status: 'approved' },
  ]);

  const list =
    mode === 'student'
      ? INITIAL_STUDENTS.filter((s) => activeBranchId === 'all' || s.branch_id === activeBranchId)
      : INITIAL_EMPLOYEES.filter((e) => activeBranchId === 'all' || e.branch_id === activeBranchId);

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="font-display text-2xl font-bold text-slate-900">Attendance &amp; Leave Management</h1>
          <p className="text-sm text-slate-500">Branch-scoped daily student and staff attendance registers.</p>
        </div>
        <div className="flex items-center gap-2">
          <input type="date" value={date} onChange={(e) => setDate(e.target.value)} className="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold" />
          <div className="inline-flex rounded-xl border border-slate-200 bg-white p-1">
            {(['student', 'employee', 'leaves'] as const).map((m) => (
              <button
                key={m}
                type="button"
                onClick={() => setMode(m)}
                className={`rounded-lg px-3 py-1.5 text-xs font-semibold capitalize ${
                  mode === m ? 'bg-blue-600 text-white' : 'text-slate-600'
                }`}
              >
                {m === 'leaves' ? 'Leave Requests' : `${m} Attendance`}
              </button>
            ))}
          </div>
        </div>
      </div>

      {mode === 'leaves' ? (
        <div className="space-y-3">
          {leaves.map((l) => (
            <div key={l.id} className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
              <div>
                <p className="font-semibold text-slate-900">{l.name} <span className="text-xs font-normal text-slate-500">({l.type})</span></p>
                <p className="text-xs text-slate-600">{l.dates} — {l.reason}</p>
              </div>
              <div className="flex items-center gap-2">
                <span className={`rounded-full px-2.5 py-0.5 text-xs font-semibold capitalize ${l.status === 'approved' ? 'bg-emerald-100 text-emerald-700' : l.status === 'rejected' ? 'bg-rose-100 text-rose-700' : 'bg-amber-100 text-amber-700'}`}>
                  {l.status}
                </span>
                {l.status === 'pending' && (
                  <>
                    <button
                      type="button"
                      onClick={() => {
                        setLeaves((prev) => prev.map((x) => (x.id === l.id ? { ...x, status: 'approved' } : x)));
                        showToast('success', 'Leave Approved', `${l.name}'s leave approved.`);
                      }}
                      className="rounded-lg bg-emerald-600 px-3 py-1 text-xs font-semibold text-white"
                    >
                      Approve
                    </button>
                    <button
                      type="button"
                      onClick={() => {
                        setLeaves((prev) => prev.map((x) => (x.id === l.id ? { ...x, status: 'rejected' } : x)));
                        showToast('info', 'Leave Rejected', `${l.name}'s leave rejected.`);
                      }}
                      className="rounded-lg bg-rose-50 px-3 py-1 text-xs font-semibold text-rose-700"
                    >
                      Reject
                    </button>
                  </>
                )}
              </div>
            </div>
          ))}
        </div>
      ) : (
        <div className="rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden">
          <table className="w-full text-left text-sm">
            <thead className="bg-slate-50 text-xs font-semibold uppercase text-slate-500">
              <tr>
                <th className="px-4 py-3">Name</th>
                <th className="px-4 py-3">Branch</th>
                <th className="px-4 py-3">Status ({date})</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {list.map((item) => {
                const key = `${mode}-${item.id}`;
                const current = statuses[key] ?? 'present';
                return (
                  <tr key={key}>
                    <td className="px-4 py-3 font-semibold text-slate-900">{item.full_name}</td>
                    <td className="px-4 py-3 text-xs text-slate-500">{item.branch_name}</td>
                    <td className="px-4 py-3">
                      <div className="flex flex-wrap gap-1.5">
                        {(['present', 'absent', 'late', 'half_day', 'leave'] as AttStatus[]).map((st) => (
                          <button
                            key={st}
                            type="button"
                            onClick={() => setStatuses((prev) => ({ ...prev, [key]: st }))}
                            className={`rounded-lg px-2.5 py-1 text-xs font-semibold capitalize transition ${
                              current === st
                                ? st === 'present'
                                  ? 'bg-emerald-600 text-white'
                                  : st === 'absent'
                                  ? 'bg-rose-600 text-white'
                                  : 'bg-amber-500 text-white'
                                : 'bg-slate-100 text-slate-600 hover:bg-slate-200'
                            }`}
                          >
                            {st.replace('_', ' ')}
                          </button>
                        ))}
                      </div>
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
          <div className="flex items-center justify-between border-t border-slate-100 p-4">
            <span className="inline-flex items-center gap-1.5 text-xs text-slate-500">
              <CheckCircle2 className="h-4 w-4 text-emerald-500" /> {list.length} record(s) ready
            </span>
            <button
              type="button"
              onClick={() => showToast('success', 'Attendance Saved', `Saved ${mode} attendance for ${date}.`)}
              className="inline-flex items-center gap-1.5 rounded-xl bg-blue-600 px-5 py-2 text-xs font-semibold text-white hover:bg-blue-700"
            >
              <Save className="h-4 w-4" /> Save Attendance
            </button>
          </div>
        </div>
      )}
    </div>
  );
};
