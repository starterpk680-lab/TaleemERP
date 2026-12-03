import React, { useEffect, useState } from 'react';
import { Clock, CreditCard, CheckCircle2, AlertCircle, Hourglass } from 'lucide-react';
import { useTenantWorkspace } from './InstitutionLayout';
import { useToast } from '../../context/ToastContext';
import { apiClient } from '../../api/client';

export interface SubmittedPaymentRecord {
  id: number;
  institution_name: string;
  institution_slug?: string;
  plan_name: string;
  billing_cycle: 'monthly' | 'yearly';
  amount: number;
  currency: string;
  payment_method: 'jazzcash' | 'easypaisa' | 'bank_transfer';
  transaction_ref: string;
  receipt_name?: string;
  status: 'pending' | 'approved' | 'rejected';
  created_at: string;
}

export const SubscriptionPage: React.FC = () => {
  const { slug, subscriptionStatus, daysRemaining } = useTenantWorkspace();
  const { showToast } = useToast();

  const [targetMs] = useState(() => Date.now() + Math.max(0, daysRemaining) * 86400000);
  const [nowMs, setNowMs] = useState(() => Date.now());

  useEffect(() => {
    const timer = setInterval(() => setNowMs(Date.now()), 1000);
    return () => clearInterval(timer);
  }, []);

  const diff = Math.max(0, targetMs - nowMs);
  const d = Math.floor(diff / 86400000);
  const h = Math.floor((diff % 86400000) / 3600000);
  const m = Math.floor((diff % 3600000) / 60000);
  const s = Math.floor((diff % 60000) / 1000);

  const [planName, setPlanName] = useState('Professional');
  const [billingCycle, setBillingCycle] = useState<'monthly' | 'yearly'>('monthly');
  const [amount, setAmount] = useState(5000);
  const [paymentMethod, setPaymentMethod] = useState<'jazzcash' | 'easypaisa' | 'bank_transfer'>('jazzcash');
  const [trxRef, setTrxRef] = useState('');
  const [receiptFile, setReceiptFile] = useState<File | null>(null);
  const [submitting, setSubmitting] = useState(false);

  const [payments, setPayments] = useState<SubmittedPaymentRecord[]>(() => {
    const saved: SubmittedPaymentRecord[] = JSON.parse(localStorage.getItem('erp_submitted_payments') || '[]');
    return saved.filter((p) => !p.institution_slug || p.institution_slug === slug);
  });

  useEffect(() => {
    apiClient
      .get(`/app/${slug}/subscription/payments`)
      .then((res) => {
        const rows = res.data?.data;
        if (Array.isArray(rows) && rows.length > 0) {
          setPayments(rows);
        }
      })
      .catch(() => {});
  }, [slug]);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setSubmitting(true);
    try {
      const instName = slug.replace(/-/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());
      const res = await apiClient
        .post(`/app/${slug}/subscription/payments`, {
          institution_name: instName,
          plan_name: planName,
          billing_cycle: billingCycle,
          amount,
          payment_method: paymentMethod,
          transaction_ref: trxRef,
          receipt_name: receiptFile?.name || null,
        })
        .catch(() => null);

      const newRecord: SubmittedPaymentRecord = res?.data?.data ?? {
        id: Date.now(),
        institution_name: instName,
        institution_slug: slug,
        plan_name: planName,
        billing_cycle: billingCycle,
        amount,
        currency: 'PKR',
        payment_method: paymentMethod,
        transaction_ref: trxRef,
        receipt_name: receiptFile?.name,
        status: 'pending',
        created_at: new Date().toISOString().slice(0, 10),
      };

      const allSaved: SubmittedPaymentRecord[] = JSON.parse(localStorage.getItem('erp_submitted_payments') || '[]');
      localStorage.setItem('erp_submitted_payments', JSON.stringify([newRecord, ...allSaved]));
      setPayments((prev) => [newRecord, ...prev]);

      showToast(
        'success',
        'Fee Submitted — Under Review',
        'Your payment is now under Super Admin review. Access will update once verified.',
      );
      setTrxRef('');
      setReceiptFile(null);
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <div className="space-y-6">
      <div>
        <h1 className="font-display text-2xl font-bold text-slate-900">Subscription &amp; Billing</h1>
        <p className="text-sm text-slate-500">
          Track your remaining trial/renewal countdown, submit PKR subscription fees, and check Super Admin verification status.
        </p>
      </div>

      {/* Live Countdown Timer Card */}
      <div className="rounded-2xl bg-gradient-to-r from-slate-950 via-blue-950 to-violet-950 p-6 text-white shadow-lg">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <span className="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1 text-xs font-semibold text-cyan-300">
              <Clock className="h-3.5 w-3.5" />
              Status: {subscriptionStatus.replace('_', ' ').toUpperCase()}
            </span>
            <h2 className="mt-3 font-display text-xl font-bold">
              {subscriptionStatus === 'trial'
                ? '7-Day Free Trial Time Remaining'
                : subscriptionStatus === 'read_only'
                ? 'Subscription Expired — Renew to Unlock Workspace'
                : 'Time Remaining Until Next Renewal'}
            </h2>
          </div>

          <div className="flex items-center gap-3 text-center">
            {[
              ['Days', d],
              ['Hours', h],
              ['Mins', m],
              ['Secs', s],
            ].map(([label, val]) => (
              <div key={label as string} className="w-16 rounded-xl border border-white/15 bg-white/10 p-2.5 backdrop-blur-sm">
                <p className="font-display text-2xl font-extrabold text-cyan-300">{String(val).padStart(2, '0')}</p>
                <p className="text-[10px] uppercase tracking-wider text-slate-300">{label}</p>
              </div>
            ))}
          </div>
        </div>
      </div>

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
        {/* Submit Subscription Fee Form */}
        <form onSubmit={handleSubmit} className="lg:col-span-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm space-y-4 text-sm">
          <div className="flex items-center gap-2">
            <CreditCard className="h-5 w-5 text-blue-600" />
            <h2 className="font-display text-lg font-bold text-slate-900">Submit Subscription Fee</h2>
          </div>

          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-xs font-semibold text-slate-700">Plan</label>
              <select
                value={planName}
                onChange={(e) => {
                  const val = e.target.value;
                  setPlanName(val);
                  const prices: Record<string, number> = { Starter: 2500, Professional: 5000, Business: 9000, Enterprise: 15000 };
                  setAmount(billingCycle === 'yearly' ? (prices[val] ?? 5000) * 10 : (prices[val] ?? 5000));
                }}
                className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2"
              >
                <option value="Starter">Starter</option>
                <option value="Professional">Professional</option>
                <option value="Business">Business</option>
                <option value="Enterprise">Enterprise</option>
              </select>
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700">Billing Cycle</label>
              <select
                value={billingCycle}
                onChange={(e) => setBillingCycle(e.target.value as 'monthly' | 'yearly')}
                className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2"
              >
                <option value="monthly">Monthly</option>
                <option value="yearly">Yearly</option>
              </select>
            </div>
          </div>

          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-xs font-semibold text-slate-700">Amount (PKR)</label>
              <input type="number" min={1} value={amount} onChange={(e) => setAmount(Number(e.target.value))} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2" />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700">Payment Method</label>
              <select value={paymentMethod} onChange={(e) => setPaymentMethod(e.target.value as any)} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2">
                <option value="jazzcash">JazzCash</option>
                <option value="easypaisa">Easypaisa</option>
                <option value="bank_transfer">Bank Transfer</option>
              </select>
            </div>
          </div>

          <div>
            <label className="block text-xs font-semibold text-slate-700">Transaction Reference *</label>
            <input required value={trxRef} onChange={(e) => setTrxRef(e.target.value)} placeholder="e.g. JC-99887766" className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2" />
          </div>

          <div>
            <label className="block text-xs font-semibold text-slate-700">Attach Receipt (Optional)</label>
            <input type="file" accept="image/*,.pdf" onChange={(e) => setReceiptFile(e.target.files?.[0] ?? null)} className="mt-1 w-full rounded-xl border border-dashed border-slate-300 p-2.5 text-xs" />
          </div>

          <button type="submit" disabled={submitting} className="w-full rounded-xl bg-gradient-to-r from-blue-600 to-violet-600 py-2.5 text-xs font-semibold text-white shadow-sm">
            {submitting ? 'Submitting...' : 'Submit Payment for Review'}
          </button>
        </form>

        {/* Payment Verification Status List */}
        <div className="lg:col-span-7 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm space-y-4">
          <h2 className="font-display text-lg font-bold text-slate-900">Submitted Subscription Payments</h2>
          {payments.length === 0 ? (
            <p className="text-sm text-slate-500">No subscription payments submitted yet.</p>
          ) : (
            <div className="space-y-3">
              {payments.map((p) => (
                <div key={p.id} className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm">
                  <div>
                    <p className="font-semibold text-slate-900">
                      {p.plan_name} ({p.billing_cycle}) — PKR {p.amount.toLocaleString()}
                    </p>
                    <p className="text-xs text-slate-500">
                      {p.payment_method.toUpperCase()} • Ref: <code>{p.transaction_ref}</code>
                      {p.receipt_name ? ` • Receipt: ${p.receipt_name}` : ''} • {p.created_at}
                    </p>
                  </div>
                  <span
                    className={`inline-flex items-center gap-1 rounded-full px-3 py-1 text-xs font-semibold ${
                      p.status === 'approved'
                        ? 'bg-emerald-100 text-emerald-700'
                        : p.status === 'rejected'
                        ? 'bg-rose-100 text-rose-700'
                        : 'bg-amber-100 text-amber-800'
                    }`}
                  >
                    {p.status === 'approved' && <CheckCircle2 className="h-3.5 w-3.5" />}
                    {p.status === 'rejected' && <AlertCircle className="h-3.5 w-3.5" />}
                    {p.status === 'pending' && <Hourglass className="h-3.5 w-3.5" />}
                    {p.status === 'pending' ? 'Under Review' : p.status === 'approved' ? 'Approved' : 'Rejected'}
                  </span>
                </div>
              ))}
            </div>
          )}
        </div>
      </div>
    </div>
  );
};
