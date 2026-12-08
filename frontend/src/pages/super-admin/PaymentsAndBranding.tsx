import React, { useEffect, useState } from 'react';
import { Check, X, Upload, Eye } from 'lucide-react';
import { useQueryClient } from '@tanstack/react-query';
import { DataTable, Column } from '../../components/ui/DataTable';
import { ConfirmDialog } from '../../components/ui/ConfirmDialog';
import { AnimatedModal } from '../../components/ui/MotionPrimitives';
import { useToast } from '../../context/ToastContext';
import { DEFAULT_APPEARANCE, useBranding } from '../../context/BrandingContext';
import { apiClient } from '../../api/client';
import { MOCK_PAYMENTS } from './superAdminMockData';

const loadMergedPayments = (): typeof MOCK_PAYMENTS => {
  try {
    const submitted: any[] = JSON.parse(localStorage.getItem('erp_submitted_payments') || '[]');
    const mapped: typeof MOCK_PAYMENTS = submitted.map((s) => ({
      id: Number(s.id),
      institution_name: s.institution_name || s.institution_slug || s.slug || 'Institution',
      plan_name: s.plan_name || 'Growth Plan',
      billing_cycle: s.billing_cycle || 'monthly',
      amount: Number(s.amount_pkr ?? s.amount ?? 0),
      currency: 'PKR',
      payment_method: s.payment_method || 'jazzcash',
      transaction_ref: s.transaction_ref || '',
      status: s.status || 'pending',
      created_at: s.created_at || s.submitted_at || new Date().toISOString().slice(0, 10),
      slug: s.institution_slug || s.slug,
      proof_url: s.receipt_name ? `Receipt: ${s.receipt_name}` : 'No receipt attached',
    }));
    return [...mapped, ...MOCK_PAYMENTS];
  } catch {
    return MOCK_PAYMENTS;
  }
};

export const PaymentVerificationPage: React.FC = () => {
  const { showToast } = useToast();
  const [payments, setPayments] = useState<typeof MOCK_PAYMENTS>(loadMergedPayments);
  const [methodFilter, setMethodFilter] = useState('all');
  const [target, setTarget] = useState<{ id: number; type: 'approve' | 'reject'; ref: string } | null>(null);
  const [reason, setReason] = useState('');
  const [proofModal, setProofModal] = useState<typeof MOCK_PAYMENTS[number] | null>(null);

  useEffect(() => {
    const refreshLocal = () => setPayments(loadMergedPayments());
    const fetchServer = () => {
      apiClient
        .get('/super-admin/payments')
        .then((res) => {
          const rows: any[] = res.data?.data;
          if (!Array.isArray(rows) || rows.length === 0) return;
          const mapped: typeof MOCK_PAYMENTS = rows.map((s) => ({
            id: Number(s.id),
            institution_name: s.institution_name || s.institution_slug || 'Institution',
            plan_name: s.plan_name || 'Professional',
            billing_cycle: s.billing_cycle || 'monthly',
            amount: Number(s.amount ?? 0),
            currency: s.currency || 'PKR',
            payment_method: s.payment_method || 'jazzcash',
            transaction_ref: s.transaction_ref || '',
            status: s.status || 'pending',
            created_at: String(s.created_at || '').slice(0, 10) || new Date().toISOString().slice(0, 10),
            slug: s.institution_slug,
            proof_url: s.receipt_name ? `Receipt: ${s.receipt_name}` : 'No receipt attached',
          }));
          setPayments([...mapped, ...MOCK_PAYMENTS]);
        })
        .catch(() => {});
    };
    fetchServer();
    window.addEventListener('storage', refreshLocal);
    window.addEventListener('focus', fetchServer);
    return () => {
      window.removeEventListener('storage', refreshLocal);
      window.removeEventListener('focus', fetchServer);
    };
  }, []);

  const filtered = methodFilter === 'all' ? payments : payments.filter((p) => p.payment_method === methodFilter);

  const syncSubmittedStorage = (id: number, newStatus: 'approved' | 'rejected', targetSlug?: string) => {
    try {
      const submitted: any[] = JSON.parse(localStorage.getItem('erp_submitted_payments') || '[]');
      const updated = submitted.map((p) => (p.id === id ? { ...p, status: newStatus } : p));
      localStorage.setItem('erp_submitted_payments', JSON.stringify(updated));

      if (newStatus === 'approved' && targetSlug) {
        const insts: any[] = JSON.parse(localStorage.getItem('erp_institutions_state') || '[]');
        const nextInsts = insts.map((i) =>
          i.slug === targetSlug ? { ...i, subscription_status: 'active' } : i,
        );
        localStorage.setItem('erp_institutions_state', JSON.stringify(nextInsts));
      }
    } catch {
      // ignore storage errors
    }
  };

  const handleConfirm = async () => {
    if (!target) return;
    if (target.type === 'reject' && reason.trim().length < 5) {
      showToast('error', 'Reason Required', 'Please provide a rejection reason.');
      return;
    }

    const existing = payments.find((p) => p.id === target.id) as (typeof MOCK_PAYMENTS[number] & { slug?: string }) | undefined;
    if (existing && existing.status !== 'pending') {
      showToast('error', 'Duplicate Blocked', 'This payment has already been processed.');
      setTarget(null);
      return;
    }

    if (target.type === 'approve') {
      await apiClient.post(`/super-admin/payments/${target.id}/approve`).catch(() => {});
      setPayments((prev) => prev.map((p) => (p.id === target.id ? { ...p, status: 'approved' } : p)));
      syncSubmittedStorage(target.id, 'approved', existing?.slug);
      showToast('success', 'Payment Verified', `Payment ${target.ref} approved & subscription renewed.`);
    } else {
      await apiClient.post(`/super-admin/payments/${target.id}/reject`, { rejection_reason: reason }).catch(() => {});
      setPayments((prev) => prev.map((p) => (p.id === target.id ? { ...p, status: 'rejected' } : p)));
      syncSubmittedStorage(target.id, 'rejected', existing?.slug);
      showToast('info', 'Payment Rejected', `Payment ${target.ref} marked rejected.`);
    }
    setTarget(null);
    setReason('');
  };

  const columns: Column<typeof MOCK_PAYMENTS[number]>[] = [
    { key: 'institution_name', header: 'Institution', sortable: true, sortValue: (r) => r.institution_name, render: (r) => <span className="font-semibold text-slate-900">{r.institution_name}</span> },
    { key: 'payment_method', header: 'Method', render: (r) => <span className="uppercase text-xs font-semibold">{r.payment_method.replace('_', ' ')}</span> },
    { key: 'transaction_ref', header: 'Transaction Ref', render: (r) => <code className="rounded bg-slate-100 px-2 py-0.5 text-xs">{r.transaction_ref}</code> },
    { key: 'amount', header: 'Amount', render: (r) => <span className="font-semibold">PKR {r.amount.toLocaleString()}</span> },
    {
      key: 'status',
      header: 'Status',
      render: (r) => (
        <span
          className={`rounded-full px-2.5 py-0.5 text-xs font-semibold capitalize ${
            r.status === 'approved' ? 'bg-emerald-100 text-emerald-700' : r.status === 'rejected' ? 'bg-rose-100 text-rose-700' : 'bg-amber-100 text-amber-700'
          }`}
        >
          {r.status}
        </span>
      ),
    },
    {
      key: 'actions',
      header: 'Verification',
      render: (r) => (
        <div className="flex items-center gap-2">
          <button
            type="button"
            onClick={() => setProofModal(r)}
            className="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-50"
          >
            <Eye className="h-3.5 w-3.5" /> Proof
          </button>
          {r.status === 'pending' && (
            <>
              <button
                type="button"
                onClick={() => setTarget({ id: r.id, type: 'approve', ref: r.transaction_ref })}
                className="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-2.5 py-1 text-xs font-semibold text-white hover:bg-emerald-700"
              >
                <Check className="h-3.5 w-3.5" /> Verify
              </button>
              <button
                type="button"
                onClick={() => setTarget({ id: r.id, type: 'reject', ref: r.transaction_ref })}
                className="inline-flex items-center gap-1 rounded-lg bg-rose-50 px-2.5 py-1 text-xs font-semibold text-rose-700 hover:bg-rose-100"
              >
                <X className="h-3.5 w-3.5" /> Reject
              </button>
            </>
          )}
        </div>
      ),
    },
  ];

  return (
    <div className="space-y-5">
      <div>
        <h1 className="font-display text-2xl font-bold text-slate-900">Manual Payment Verification</h1>
        <p className="text-sm text-slate-500">Verify JazzCash, Easypaisa, and Bank Transfer receipts before renewing subscriptions.</p>
      </div>
      <DataTable
        data={filtered}
        columns={columns}
        searchPlaceholder="Search transaction ref or institution..."
        searchFilter={(r, q) => r.institution_name.toLowerCase().includes(q) || r.transaction_ref.toLowerCase().includes(q)}
        toolbarExtra={
          <select
            value={methodFilter}
            onChange={(e) => setMethodFilter(e.target.value)}
            className="rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-700"
          >
            <option value="all">All Methods</option>
            <option value="jazzcash">JazzCash</option>
            <option value="easypaisa">Easypaisa</option>
            <option value="bank_transfer">Bank Transfer</option>
          </select>
        }
      />

      <ConfirmDialog
        open={!!target}
        onClose={() => setTarget(null)}
        onConfirm={handleConfirm}
        title={target?.type === 'approve' ? 'Verify Payment & Renew Subscription' : 'Reject Payment'}
        description={
          target?.type === 'approve'
            ? `Verify transaction ${target?.ref}? Subscription will be activated/renewed immediately.`
            : `Reject transaction ${target?.ref}? Enter the rejection reason below.`
        }
        confirmLabel={target?.type === 'approve' ? 'Approve & Renew' : 'Reject Payment'}
        variant={target?.type === 'reject' ? 'danger' : 'primary'}
      >
        {target?.type === 'reject' && (
          <textarea
            value={reason}
            onChange={(e) => setReason(e.target.value)}
            rows={3}
            placeholder="Reason for rejection..."
            className="w-full rounded-xl border border-slate-300 p-2.5 text-sm"
          />
        )}
      </ConfirmDialog>

      <AnimatedModal open={!!proofModal} onClose={() => setProofModal(null)} title="Payment Proof Preview">
        {proofModal && (
          <div className="space-y-3 text-sm">
            <p><strong>Institution:</strong> {proofModal.institution_name}</p>
            <p><strong>Method:</strong> {proofModal.payment_method.toUpperCase()}</p>
            <p><strong>Reference:</strong> {proofModal.transaction_ref}</p>
            <p><strong>Amount:</strong> PKR {proofModal.amount.toLocaleString()}</p>
            <div className="rounded-xl border border-dashed border-slate-300 bg-slate-50 p-6 text-center text-xs text-slate-500">
              Receipt image served securely via authenticated endpoint (`/api/v1/super-admin/payments/{proofModal.id}/proof`).
            </div>
          </div>
        )}
      </AnimatedModal>
    </div>
  );
};

export const BrandingSettingsPage: React.FC = () => {
  const { branding } = useBranding();
  const queryClient = useQueryClient();
  const { showToast } = useToast();

  const [platformName, setPlatformName] = useState(branding.platform_name);
  const [tagline, setTagline] = useState(branding.tagline);
  const [logoPreview, setLogoPreview] = useState<string | null>(branding.logo_url);
  const [logoFile, setLogoFile] = useState<File | null>(null);
  const [saving, setSaving] = useState(false);
  const [appearance, setAppearance] = useState({ ...DEFAULT_APPEARANCE, ...branding.appearance_settings });

  useEffect(() => {
    setAppearance({ ...DEFAULT_APPEARANCE, ...branding.appearance_settings });
  }, [branding.appearance_settings]);

  const handleFileChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;
    setLogoFile(file);
    setLogoPreview(URL.createObjectURL(file));
  };

  const handleSave = async (e: React.FormEvent) => {
    e.preventDefault();
    setSaving(true);
    try {
      const formData = new FormData();
      formData.append('platform_name', platformName);
      formData.append('tagline', tagline);
      Object.entries(appearance).forEach(([key, value]) => formData.append(`appearance_settings[${key}]`, String(value)));
      if (logoFile) formData.append('logo', logoFile);

      const response = await apiClient.post('/super-admin/branding', formData, {
        headers: { 'Content-Type': 'multipart/form-data' },
      });

      queryClient.setQueryData(['public-branding'], response.data.data);

      showToast('success', 'Appearance published', 'Your typography and branding settings are now active across the platform.');
    } catch (error: any) {
      const message = error?.response?.data?.message || 'Settings could not be saved. Check your connection and try again.';
      showToast('error', 'Could not save appearance', message);
    } finally {
      setSaving(false);
    }
  };

  return (
    <div className="max-w-3xl space-y-6">
      <div>
        <h1 className="font-display text-2xl font-bold text-slate-900">Appearance &amp; branding</h1>
        <p className="text-sm text-slate-500">
          Set a clear, comfortable type style and platform identity. Preview changes before publishing them everywhere.
        </p>
      </div>

      <form onSubmit={handleSave} className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm space-y-5">
        <div>
          <label className="block text-xs font-semibold text-slate-700">Platform Name *</label>
          <input
            required
            value={platformName}
            onChange={(e) => setPlatformName(e.target.value)}
            className="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-600 focus:outline-none"
          />
        </div>

        <div>
          <label className="block text-xs font-semibold text-slate-700">Tagline</label>
          <input
            value={tagline}
            onChange={(e) => setTagline(e.target.value)}
            className="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-600 focus:outline-none"
          />
        </div>

        <div>
          <label className="block text-xs font-semibold text-slate-700">Platform Logo (PNG, JPG, WEBP, SVG)</label>
          <div className="mt-2 flex flex-wrap items-center gap-4">
            <div className="flex h-16 w-44 items-center justify-center rounded-xl border border-dashed border-slate-300 bg-slate-50 p-2">
              {logoPreview ? (
                <img src={logoPreview} alt="Logo Preview" className="max-h-12 w-auto object-contain" />
              ) : (
                <span className="text-xs text-slate-400">No logo uploaded</span>
              )}
            </div>
            <label className="inline-flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">
              <Upload className="h-4 w-4 text-blue-600" />
              Upload / Replace Logo
              <input type="file" accept="image/*" onChange={handleFileChange} className="hidden" />
            </label>
          </div>
        </div>

        <section className="border-t border-slate-100 pt-5" aria-labelledby="typography-title">
          <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
            <div>
              <h2 id="typography-title" className="font-display text-base font-bold text-slate-900">Typography</h2>
              <p className="mt-1 text-xs text-slate-500">Choose a readable sans-serif for the full workspace. Your preview updates as you adjust it.</p>
            </div>
            <button type="button" onClick={() => setAppearance({ ...DEFAULT_APPEARANCE })} className="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-600 transition hover:bg-slate-50">Reset defaults</button>
          </div>
          <div className="grid gap-4 sm:grid-cols-2">
            <label className="block text-xs font-semibold text-slate-700">Body font
              <select value={appearance.body_font} onChange={(e) => setAppearance((a) => ({ ...a, body_font: e.target.value }))} className="mt-1.5 w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm font-normal">
                <option>Inter</option><option>Plus Jakarta Sans</option><option>Roboto</option><option value="system-ui">System default</option>
              </select>
            </label>
            <label className="block text-xs font-semibold text-slate-700">Heading font
              <select value={appearance.heading_font} onChange={(e) => setAppearance((a) => ({ ...a, heading_font: e.target.value }))} className="mt-1.5 w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm font-normal">
                <option>Inter</option><option>Plus Jakarta Sans</option><option>Roboto</option><option value="system-ui">System default</option>
              </select>
            </label>
            <label className="block text-xs font-semibold text-slate-700">Base text size <span className="font-normal text-slate-500">{appearance.base_font_size}px</span>
              <input type="range" min="12" max="18" step="1" value={appearance.base_font_size} onChange={(e) => setAppearance((a) => ({ ...a, base_font_size: Number(e.target.value) }))} className="mt-3 w-full accent-blue-600" />
            </label>
            <label className="block text-xs font-semibold text-slate-700">Heading weight
              <select value={appearance.heading_weight} onChange={(e) => setAppearance((a) => ({ ...a, heading_weight: Number(e.target.value) }))} className="mt-1.5 w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm font-normal">
                <option value="600">Semibold</option><option value="700">Bold</option><option value="800">Extra bold</option>
              </select>
            </label>
            <label className="block text-xs font-semibold text-slate-700 sm:col-span-2">Line spacing <span className="font-normal text-slate-500">{appearance.line_height.toFixed(1)}</span>
              <input type="range" min="1.3" max="1.8" step="0.1" value={appearance.line_height} onChange={(e) => setAppearance((a) => ({ ...a, line_height: Number(e.target.value) }))} className="mt-3 w-full accent-blue-600" />
            </label>
          </div>
          <div className="mt-4 rounded-2xl border border-slate-200 bg-slate-50 p-5" style={{ fontFamily: appearance.body_font === 'system-ui' ? 'system-ui' : `'${appearance.body_font}', system-ui, sans-serif`, fontSize: `${appearance.base_font_size}px`, lineHeight: appearance.line_height }}>
            <p className="text-[10px] font-semibold uppercase tracking-[.14em] text-blue-600">Live preview · {platformName || 'TaleemERP'}</p>
            <h3 className="mt-2 text-xl text-slate-900" style={{ fontFamily: appearance.heading_font === 'system-ui' ? 'system-ui' : `'${appearance.heading_font}', system-ui, sans-serif`, fontWeight: appearance.heading_weight }}>A clearer day at school.</h3>
            <p className="mt-1 text-sm text-slate-600">Attendance, fee records, and student updates in a type style that feels right to your team.</p>
          </div>
        </section>

        <button
          type="submit"
          disabled={saving}
          className="rounded-xl bg-gradient-to-r from-blue-600 to-violet-600 px-6 py-2.5 text-sm font-semibold text-white shadow-sm hover:opacity-95"
        >
          {saving ? 'Saving...' : 'Save & Publish Globally'}
        </button>
      </form>
    </div>
  );
};
