import React, { useState } from 'react';
import { Plus, Receipt, Printer, DollarSign } from 'lucide-react';
import { DataTable, Column } from '../../components/ui/DataTable';
import { AnimatedModal } from '../../components/ui/MotionPrimitives';
import { useTenantWorkspace } from './InstitutionLayout';
import { useToast } from '../../context/ToastContext';
import { useLiveModuleState } from '../../hooks/useLiveModuleState';

interface InvoiceRow {
  id: number;
  branch_id: number;
  invoice_no: string;
  student_name: string;
  admission_no: string;
  billing_month: string;
  total_amount: number;
  paid_amount: number;
  balance_due: number;
  status: 'unpaid' | 'partial' | 'paid';
}

const INITIAL_INVOICES: InvoiceRow[] = [
  { id: 1, branch_id: 1, invoice_no: 'INV-202612-1', student_name: 'Zainab Fatima', admission_no: 'ADM-2026-1001', billing_month: '2026-12', total_amount: 4500, paid_amount: 4500, balance_due: 0, status: 'paid' },
  { id: 2, branch_id: 1, invoice_no: 'INV-202612-2', student_name: 'Hamza Tariq', admission_no: 'ADM-2026-1002', billing_month: '2026-12', total_amount: 3800, paid_amount: 2000, balance_due: 1800, status: 'partial' },
  { id: 3, branch_id: 2, invoice_no: 'INV-202612-3', student_name: 'Bilal Ahmed', admission_no: 'ADM-2026-2001', billing_month: '2026-12', total_amount: 6500, paid_amount: 0, balance_due: 6500, status: 'unpaid' },
];

export const FeeManagementPage: React.FC = () => {
  const { slug, activeBranchId } = useTenantWorkspace();
  const { showToast } = useToast();

  const [tab, setTab] = useState<'invoices' | 'defaulters' | 'ledger'>('invoices');
  const [invoices, setInvoices] = useLiveModuleState<InvoiceRow[]>(`tenant:${slug}`, 'fee_invoices', INITIAL_INVOICES);
  const [ledger, setLedger] = useLiveModuleState(`tenant:${slug}`, 'fee_ledger', [
    { id: 1, type: 'debit', ref: 'INV-202612-1', student: 'Zainab Fatima', amount: 4500, desc: 'Monthly Fee 2026-12' },
    { id: 2, type: 'credit', ref: 'RCPT-20261203-101', student: 'Zainab Fatima', amount: 4500, desc: 'Cash Payment Received' },
    { id: 3, type: 'credit', ref: 'RCPT-20261203-102', student: 'Hamza Tariq', amount: 2000, desc: 'Partial Payment (JazzCash)' },
  ]);

  const [collectTarget, setCollectTarget] = useState<InvoiceRow | null>(null);
  const [payAmount, setPayAmount] = useState(0);
  const [payMethod, setPayMethod] = useState('cash');
  const [receiptTarget, setReceiptTarget] = useState<InvoiceRow | null>(null);

  const scoped = invoices.filter((i) => activeBranchId === 'all' || i.branch_id === activeBranchId);
  const displayed = tab === 'defaulters' ? scoped.filter((i) => i.balance_due > 0) : scoped;

  const totalBilled = scoped.reduce((s, i) => s + i.total_amount, 0);
  const totalCollected = scoped.reduce((s, i) => s + i.paid_amount, 0);
  const totalPending = scoped.reduce((s, i) => s + i.balance_due, 0);

  const handleCollect = (e: React.FormEvent) => {
    e.preventDefault();
    if (!collectTarget || payAmount <= 0 || payAmount > collectTarget.balance_due) {
      showToast('error', 'Invalid Amount', 'Payment must be between 1 and remaining balance.');
      return;
    }

    const newPaid = collectTarget.paid_amount + payAmount;
    const newBalance = collectTarget.total_amount - newPaid;
    const newStatus: InvoiceRow['status'] = newBalance <= 0 ? 'paid' : 'partial';

    setInvoices((prev) =>
      prev.map((inv) =>
        inv.id === collectTarget.id ? { ...inv, paid_amount: newPaid, balance_due: newBalance, status: newStatus } : inv,
      ),
    );
    setLedger((prev) => [
      {
        id: Date.now(),
        type: 'credit',
        ref: `RCPT-${Math.floor(1000 + Math.random() * 9000)}`,
        student: collectTarget.student_name,
        amount: payAmount,
        desc: `Fee Payment (${payMethod})`,
      },
      ...prev,
    ]);
    showToast('success', 'Payment Collected', `PKR ${payAmount.toLocaleString()} recorded in immutable ledger.`);
    setCollectTarget(null);
  };

  const columns: Column<InvoiceRow>[] = [
    {
      key: 'student_name',
      header: 'Student & Invoice',
      sortable: true,
      sortValue: (r) => r.student_name,
      render: (r) => (
        <div>
          <p className="font-semibold text-slate-900">{r.student_name}</p>
          <p className="text-xs text-slate-500">{r.invoice_no} • {r.billing_month}</p>
        </div>
      ),
    },
    { key: 'total_amount', header: 'Total (PKR)', render: (r) => `Rs. ${r.total_amount.toLocaleString()}` },
    { key: 'paid_amount', header: 'Paid (PKR)', render: (r) => <span className="text-emerald-700 font-semibold">Rs. {r.paid_amount.toLocaleString()}</span> },
    { key: 'balance_due', header: 'Balance Due', render: (r) => <span className="text-rose-600 font-semibold">Rs. {r.balance_due.toLocaleString()}</span> },
    {
      key: 'status',
      header: 'Status',
      render: (r) => (
        <span className={`rounded-full px-2.5 py-0.5 text-xs font-semibold capitalize ${r.status === 'paid' ? 'bg-emerald-100 text-emerald-700' : r.status === 'partial' ? 'bg-amber-100 text-amber-700' : 'bg-rose-100 text-rose-700'}`}>
          {r.status}
        </span>
      ),
    },
    {
      key: 'actions',
      header: 'Actions',
      render: (r) => (
        <div className="flex items-center gap-2">
          {r.balance_due > 0 && (
            <button
              type="button"
              onClick={() => {
                setCollectTarget(r);
                setPayAmount(r.balance_due);
              }}
              className="inline-flex items-center gap-1 rounded-lg bg-blue-600 px-2.5 py-1 text-xs font-semibold text-white hover:bg-blue-700"
            >
              <DollarSign className="h-3.5 w-3.5" /> Collect
            </button>
          )}
          <button
            type="button"
            onClick={() => setReceiptTarget(r)}
            className="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-semibold text-slate-700"
          >
            <Receipt className="h-3.5 w-3.5" /> Receipt
          </button>
        </div>
      ),
    },
  ];

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="font-display text-2xl font-bold text-slate-900">Fee Management &amp; PKR Ledger</h1>
          <p className="text-sm text-slate-500">Monthly challans, partial payments, defaulters, and immutable ledger entries.</p>
        </div>
        <button
          type="button"
          onClick={() => showToast('success', 'Monthly Challans Ready', 'Generated monthly fee invoices for active students.')}
          className="inline-flex items-center gap-1.5 rounded-xl bg-gradient-to-r from-blue-600 to-violet-600 px-4 py-2 text-xs font-semibold text-white shadow-sm"
        >
          <Plus className="h-4 w-4" /> Generate Monthly Fee
        </button>
      </div>

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
          <p className="text-xs text-slate-500">Total Billed (PKR)</p>
          <p className="mt-1 font-display text-2xl font-bold text-slate-900">Rs. {totalBilled.toLocaleString()}</p>
        </div>
        <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
          <p className="text-xs text-slate-500">Collected (PKR)</p>
          <p className="mt-1 font-display text-2xl font-bold text-emerald-600">Rs. {totalCollected.toLocaleString()}</p>
        </div>
        <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
          <p className="text-xs text-slate-500">Outstanding Balance (PKR)</p>
          <p className="mt-1 font-display text-2xl font-bold text-rose-600">Rs. {totalPending.toLocaleString()}</p>
        </div>
      </div>

      <div className="inline-flex rounded-xl border border-slate-200 bg-white p-1">
        {(['invoices', 'defaulters', 'ledger'] as const).map((t) => (
          <button
            key={t}
            type="button"
            onClick={() => setTab(t)}
            className={`rounded-lg px-4 py-1.5 text-xs font-semibold capitalize ${tab === t ? 'bg-blue-600 text-white' : 'text-slate-600'}`}
          >
            {t === 'ledger' ? 'Immutable Ledger' : t}
          </button>
        ))}
      </div>

      {tab === 'ledger' ? (
        <div className="rounded-2xl border border-slate-200 bg-white overflow-hidden shadow-sm">
          <table className="w-full text-left text-sm">
            <thead className="bg-slate-50 text-xs font-semibold uppercase text-slate-500">
              <tr>
                <th className="px-4 py-3">Reference</th>
                <th className="px-4 py-3">Student</th>
                <th className="px-4 py-3">Entry</th>
                <th className="px-4 py-3">Amount (PKR)</th>
                <th className="px-4 py-3">Description</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {ledger.map((l) => (
                <tr key={l.id}>
                  <td className="px-4 py-3 font-mono text-xs">{l.ref}</td>
                  <td className="px-4 py-3 font-medium">{l.student}</td>
                  <td className="px-4 py-3">
                    <span className={`rounded-full px-2 py-0.5 text-xs font-semibold uppercase ${l.type === 'credit' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700'}`}>
                      {l.type}
                    </span>
                  </td>
                  <td className="px-4 py-3 font-semibold">Rs. {l.amount.toLocaleString()}</td>
                  <td className="px-4 py-3 text-slate-600">{l.desc}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      ) : (
        <DataTable
          data={displayed}
          columns={columns}
          searchPlaceholder="Search student or invoice #..."
          searchFilter={(r, q) => r.student_name.toLowerCase().includes(q) || r.invoice_no.toLowerCase().includes(q)}
        />
      )}

      <AnimatedModal open={!!collectTarget} onClose={() => setCollectTarget(null)} title="Collect Fee Payment">
        {collectTarget && (
          <form onSubmit={handleCollect} className="space-y-4 text-sm">
            <p>Collecting for <strong>{collectTarget.student_name}</strong> ({collectTarget.invoice_no})</p>
            <div>
              <label className="block text-xs font-semibold text-slate-700">Amount (PKR) — Max Rs. {collectTarget.balance_due}</label>
              <input type="number" min={1} max={collectTarget.balance_due} value={payAmount} onChange={(e) => setPayAmount(Number(e.target.value))} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2" />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700">Method</label>
              <select value={payMethod} onChange={(e) => setPayMethod(e.target.value)} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2">
                <option value="cash">Cash</option>
                <option value="jazzcash">JazzCash</option>
                <option value="easypaisa">Easypaisa</option>
                <option value="bank_transfer">Bank Transfer</option>
              </select>
            </div>
            <button type="submit" className="w-full rounded-xl bg-blue-600 py-2.5 font-semibold text-white">
              Confirm &amp; Issue Receipt
            </button>
          </form>
        )}
      </AnimatedModal>

      <AnimatedModal open={!!receiptTarget} onClose={() => setReceiptTarget(null)} title="Printable Fee Receipt / Challan">
        {receiptTarget && (
          <div className="space-y-4 text-sm">
            <div className="rounded-xl border border-slate-200 bg-slate-50 p-4 space-y-1.5">
              <p className="font-bold text-slate-900">{receiptTarget.student_name} ({receiptTarget.admission_no})</p>
              <p className="text-xs text-slate-600">Invoice: {receiptTarget.invoice_no} • Month: {receiptTarget.billing_month}</p>
              <p>Total: <strong>Rs. {receiptTarget.total_amount.toLocaleString()}</strong></p>
              <p>Paid: <strong className="text-emerald-700">Rs. {receiptTarget.paid_amount.toLocaleString()}</strong></p>
              <p>Balance: <strong className="text-rose-600">Rs. {receiptTarget.balance_due.toLocaleString()}</strong></p>
            </div>
            <button type="button" onClick={() => window.print()} className="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-slate-900 py-2.5 font-semibold text-white">
              <Printer className="h-4 w-4" /> Print Receipt
            </button>
          </div>
        )}
      </AnimatedModal>
    </div>
  );
};
