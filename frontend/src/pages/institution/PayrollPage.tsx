import React, { useState } from 'react';
import { Check, Printer, Banknote, Plus } from 'lucide-react';
import { AnimatedModal } from '../../components/ui/MotionPrimitives';
import { INITIAL_EMPLOYEES } from './institutionMockData';
import { useToast } from '../../context/ToastContext';
import { useTenantWorkspace } from './InstitutionLayout';
import { useLiveModuleState } from '../../hooks/useLiveModuleState';

export const PayrollPage: React.FC = () => {
  const { slug } = useTenantWorkspace();
  const { showToast } = useToast();
  const [month, setMonth] = useState('2026-12');
  const [payrollStatus, setPayrollStatus] = useLiveModuleState<'draft' | 'approved' | 'paid'>(`tenant:${slug}`, `payroll_status_${month}`, 'draft');
  const [slipTarget, setSlipTarget] = useState<typeof INITIAL_EMPLOYEES[number] | null>(null);
  const [advances, setAdvances] = useLiveModuleState(`tenant:${slug}`, 'payroll_advances', [
    { id: 1, employee: 'Sanaullah Khan', amount: 5000, date: '2026-11-20', status: 'pending' },
  ]);
  const [advOpen, setAdvOpen] = useState(false);
  const [advAmount, setAdvAmount] = useState(5000);

  const totalNet = INITIAL_EMPLOYEES.reduce((s, e) => s + e.net_salary_pkr, 0);

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="font-display text-2xl font-bold text-slate-900">Salary &amp; Monthly Payroll</h1>
          <p className="text-sm text-slate-500">Locked monthly payroll snapshots, advances/loans, and printable salary slips.</p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <input type="month" value={month} onChange={(e) => setMonth(e.target.value)} className="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold" />
          <button type="button" onClick={() => setAdvOpen(true)} className="inline-flex items-center gap-1 rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700">
            <Plus className="h-4 w-4" /> Record Advance
          </button>
          {payrollStatus === 'draft' && (
            <button
              type="button"
              onClick={() => {
                setPayrollStatus('approved');
                showToast('success', 'Payroll Approved', `Payroll snapshot for ${month} approved.`);
              }}
              className="inline-flex items-center gap-1 rounded-xl bg-blue-600 px-4 py-2 text-xs font-semibold text-white"
            >
              <Check className="h-4 w-4" /> Approve Payroll
            </button>
          )}
          {payrollStatus === 'approved' && (
            <button
              type="button"
              onClick={() => {
                setPayrollStatus('paid');
                showToast('success', 'Payroll Paid', `All salary slips for ${month} finalized.`);
              }}
              className="inline-flex items-center gap-1 rounded-xl bg-emerald-600 px-4 py-2 text-xs font-semibold text-white"
            >
              <Banknote className="h-4 w-4" /> Mark Paid
            </button>
          )}
        </div>
      </div>

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
          <p className="text-xs text-slate-500">Payroll Month &amp; Status</p>
          <p className="mt-1 font-display text-xl font-bold text-slate-900">{month} ({payrollStatus.toUpperCase()})</p>
        </div>
        <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
          <p className="text-xs text-slate-500">Employees Included</p>
          <p className="mt-1 font-display text-xl font-bold text-slate-900">{INITIAL_EMPLOYEES.length}</p>
        </div>
        <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
          <p className="text-xs text-slate-500">Total Net Payroll (PKR)</p>
          <p className="mt-1 font-display text-xl font-bold text-emerald-600">Rs. {totalNet.toLocaleString()}</p>
        </div>
      </div>

      <div className="rounded-2xl border border-slate-200 bg-white overflow-hidden shadow-sm">
        <table className="w-full text-left text-sm">
          <thead className="bg-slate-50 text-xs font-semibold uppercase text-slate-500">
            <tr>
              <th className="px-4 py-3">Employee</th>
              <th className="px-4 py-3">Basic (PKR)</th>
              <th className="px-4 py-3">Gross (PKR)</th>
              <th className="px-4 py-3">Net Payable (PKR)</th>
              <th className="px-4 py-3">Salary Slip</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {INITIAL_EMPLOYEES.map((e) => (
              <tr key={e.id}>
                <td className="px-4 py-3">
                  <p className="font-semibold text-slate-900">{e.full_name}</p>
                  <p className="text-xs text-slate-500">{e.employee_code} • {e.designation}</p>
                </td>
                <td className="px-4 py-3">Rs. {e.basic_salary_pkr.toLocaleString()}</td>
                <td className="px-4 py-3">Rs. {e.gross_salary_pkr.toLocaleString()}</td>
                <td className="px-4 py-3 font-bold text-emerald-700">Rs. {e.net_salary_pkr.toLocaleString()}</td>
                <td className="px-4 py-3">
                  <button
                    type="button"
                    onClick={() => setSlipTarget(e)}
                    className="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                  >
                    <Printer className="h-3.5 w-3.5" /> View Slip
                  </button>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>

      <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <h2 className="font-display text-base font-bold text-slate-900">Salary Advances &amp; Loans</h2>
        <div className="mt-3 space-y-2 text-sm">
          {advances.map((a) => (
            <div key={a.id} className="flex items-center justify-between rounded-xl bg-slate-50 p-3 border border-slate-100">
              <span><strong>{a.employee}</strong> — {a.date}</span>
              <span className="font-semibold text-slate-900">PKR {a.amount.toLocaleString()} ({a.status})</span>
            </div>
          ))}
        </div>
      </div>

      <AnimatedModal open={!!slipTarget} onClose={() => setSlipTarget(null)} title="Printable Salary Slip">
        {slipTarget && (
          <div className="space-y-4 text-sm">
            <div className="rounded-xl border border-slate-200 bg-slate-50 p-4 space-y-1.5">
              <p className="font-bold text-slate-900">{slipTarget.full_name} ({slipTarget.employee_code})</p>
              <p className="text-xs text-slate-600">{slipTarget.designation} • Month: {month}</p>
              <p>Basic Salary: <strong>Rs. {slipTarget.basic_salary_pkr.toLocaleString()}</strong></p>
              <p>Gross Salary: <strong>Rs. {slipTarget.gross_salary_pkr.toLocaleString()}</strong></p>
              <p>Net Payable: <strong className="text-emerald-700">Rs. {slipTarget.net_salary_pkr.toLocaleString()}</strong></p>
            </div>
            <button type="button" onClick={() => window.print()} className="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-slate-900 py-2.5 font-semibold text-white">
              <Printer className="h-4 w-4" /> Print Salary Slip
            </button>
          </div>
        )}
      </AnimatedModal>

      <AnimatedModal open={advOpen} onClose={() => setAdvOpen(false)} title="Record Salary Advance">
        <div className="space-y-4 text-sm">
          <div>
            <label className="block text-xs font-semibold text-slate-700">Advance Amount (PKR)</label>
            <input type="number" value={advAmount} onChange={(e) => setAdvAmount(Number(e.target.value))} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2" />
          </div>
          <button
            type="button"
            onClick={() => {
              setAdvances((prev) => [{ id: Date.now(), employee: INITIAL_EMPLOYEES[0].full_name, amount: advAmount, date: new Date().toISOString().slice(0, 10), status: 'pending' }, ...prev]);
              showToast('success', 'Advance Recorded', 'Will be auto-deducted in next payroll run.');
              setAdvOpen(false);
            }}
            className="w-full rounded-xl bg-blue-600 py-2.5 font-semibold text-white"
          >
            Save Advance
          </button>
        </div>
      </AnimatedModal>
    </div>
  );
};
