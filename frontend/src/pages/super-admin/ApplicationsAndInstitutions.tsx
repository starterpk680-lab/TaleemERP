import React, { useEffect, useState } from 'react';
import { Check, X, Plus, Ban, RefreshCw, Eye, Pencil, Lock, Database, Download, RotateCcw, Trash2 } from 'lucide-react';
import { DataTable, Column } from '../../components/ui/DataTable';
import { ConfirmDialog } from '../../components/ui/ConfirmDialog';
import { AnimatedModal } from '../../components/ui/MotionPrimitives';
import { useToast } from '../../context/ToastContext';
import { apiClient } from '../../api/client';
import { MOCK_APPLICATIONS, MOCK_INSTITUTIONS } from './superAdminMockData';
import { DEFAULT_PUBLIC_PLANS } from '../../data/defaultCms';
import { useLiveModuleState } from '../../hooks/useLiveModuleState';

export const ApplicationsPage: React.FC = () => {
  const { showToast } = useToast();
  const [apps, setApps] = useLiveModuleState('super_admin', 'applications', (() => {
    const localApps: any[] = JSON.parse(localStorage.getItem('erp_submitted_applications') || '[]');
    return [...localApps, ...MOCK_APPLICATIONS];
  })());
  const [statusFilter, setStatusFilter] = useState('all');
  const [actionTarget, setActionTarget] = useState<{ id: number; type: 'approve' | 'reject'; name: string } | null>(null);
  const [detailApp, setDetailApp] = useState<any | null>(null);
  const [customFeePkr, setCustomFeePkr] = useState<number>(2500);
  const [billingCycle, setBillingCycle] = useState<'monthly' | 'yearly'>('monthly');
  const [reason, setReason] = useState('');
  const [notes, setNotes] = useState('');

  const filtered = statusFilter === 'all' ? apps : apps.filter((a) => a.status === statusFilter);

  const handleConfirm = async () => {
    if (!actionTarget) return;
    if (actionTarget.type === 'reject' && reason.trim().length < 5) {
      showToast('error', 'Reason Required', 'Please enter a rejection reason (min 5 characters).');
      return;
    }

    try {
      if (actionTarget.type === 'approve') {
        await apiClient.post(`/super-admin/applications/${actionTarget.id}/approve`, { internal_notes: notes }).catch(() => {});
        const targetApp = apps.find((a) => a.id === actionTarget.id);
        setApps((prev) => prev.map((a) => (a.id === actionTarget.id ? { ...a, status: 'approved' } : a)));
        if (targetApp) {
          const existingInsts: any[] = JSON.parse(localStorage.getItem('erp_institutions_state') || 'null') || MOCK_INSTITUTIONS;
          if (!existingInsts.some((i) => i.slug === targetApp.slug)) {
            localStorage.setItem(
              'erp_institutions_state',
              JSON.stringify([
                {
                  id: Date.now(),
                  name: targetApp.institution_name,
                  slug: targetApp.slug,
                  type: targetApp.institution_type || 'school',
                  owner_name: targetApp.owner_name,
                  email: targetApp.email,
                  phone: targetApp.phone,
                  city: targetApp.city || '—',
                  estimated_students: targetApp.estimated_students || 150,
                  branches_count: 1,
                  plan_name: 'Starter',
                  billing_cycle: 'monthly',
                  custom_fee_pkr: targetApp.custom_fee_pkr ?? 2500,
                  notes: notes || 'Approved — 7-day free trial active.',
                  subscription_status: 'trial',
                  ends_at: new Date(Date.now() + 7 * 86400000).toISOString().slice(0, 10),
                  status: 'active',
                },
                ...existingInsts,
              ]),
            );
          }
        }
        showToast('success', 'Application Approved', `${actionTarget.name} workspace created & 7-day trial activated.`);
      } else {
        await apiClient.post(`/super-admin/applications/${actionTarget.id}/reject`, { rejection_reason: reason, internal_notes: notes }).catch(() => {});
        setApps((prev) => prev.map((a) => (a.id === actionTarget.id ? { ...a, status: 'rejected' } : a)));
        showToast('info', 'Application Rejected', `${actionTarget.name} has been rejected.`);
      }
    } finally {
      setActionTarget(null);
      setReason('');
      setNotes('');
    }
  };

  const columns: Column<any>[] = [
    {
      key: 'institution_name',
      header: 'Institution',
      sortable: true,
      sortValue: (r) => r.institution_name,
      render: (r) => (
        <button
          type="button"
          onClick={() => {
            setDetailApp(r);
            setCustomFeePkr(r.custom_fee_pkr ?? 2500);
            setBillingCycle(r.billing_cycle ?? 'monthly');
            setNotes(r.internal_notes ?? '');
          }}
          className="text-left group max-w-[230px]"
        >
          <p className="font-semibold text-slate-900 group-hover:text-blue-600 truncate">{r.institution_name}</p>
          <p className="text-xs text-slate-500 truncate">yourdomain.store/app/{r.slug}</p>
        </button>
      ),
    },
    {
      key: 'owner_name',
      header: 'Applicant',
      render: (r) => (
        <div className="whitespace-nowrap">
          <p className="font-medium text-slate-800">{r.owner_name}</p>
          <p className="text-xs text-slate-500">{r.phone}</p>
        </div>
      ),
    },
    { key: 'city', header: 'City', render: (r) => <span className="whitespace-nowrap">{r.city || '—'}</span> },
    {
      key: 'status',
      header: 'Status',
      sortable: true,
      sortValue: (r) => r.status,
      render: (r) => (
        <span
          className={`inline-block whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold capitalize ${
            r.status === 'approved'
              ? 'bg-emerald-100 text-emerald-700'
              : r.status === 'rejected'
              ? 'bg-rose-100 text-rose-700'
              : 'bg-amber-100 text-amber-700'
          }`}
        >
          {r.status}
        </span>
      ),
    },
    {
      key: 'actions',
      header: 'Actions',
      render: (r) => (
        <div className="flex items-center gap-1.5 whitespace-nowrap">
          <button
            type="button"
            onClick={() => {
              setDetailApp(r);
              setCustomFeePkr(r.custom_fee_pkr ?? 2500);
              setBillingCycle(r.billing_cycle ?? 'monthly');
              setNotes(r.internal_notes ?? '');
            }}
            className="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-50"
          >
            <Eye className="h-3.5 w-3.5" /> Details
          </button>
          {r.status === 'pending' && (
            <>
              <button
                type="button"
                onClick={() => setActionTarget({ id: r.id, type: 'approve', name: r.institution_name })}
                className="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-2.5 py-1 text-xs font-semibold text-white hover:bg-emerald-700"
              >
                <Check className="h-3.5 w-3.5" /> Approve
              </button>
              <button
                type="button"
                onClick={() => setActionTarget({ id: r.id, type: 'reject', name: r.institution_name })}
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
        <h1 className="font-display text-2xl font-bold text-slate-900">Institution Applications</h1>
        <p className="text-sm text-slate-500">Click any institution to inspect full registration details, set subscription fees, or approve a 7-day trial.</p>
      </div>

      <DataTable
        data={filtered}
        columns={columns}
        searchPlaceholder="Search institution, owner, or slug..."
        searchFilter={(r, q) =>
          r.institution_name.toLowerCase().includes(q) ||
          r.owner_name.toLowerCase().includes(q) ||
          r.slug.toLowerCase().includes(q)
        }
        toolbarExtra={
          <select
            value={statusFilter}
            onChange={(e) => setStatusFilter(e.target.value)}
            className="rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-700"
          >
            <option value="all">All Statuses</option>
            <option value="pending">Pending</option>
            <option value="approved">Approved</option>
            <option value="rejected">Rejected</option>
          </select>
        }
      />

      <AnimatedModal open={!!detailApp} onClose={() => setDetailApp(null)} title="Application Registration Details">
        {detailApp && (
          <div className="space-y-4 text-sm">
            <div className="grid grid-cols-2 gap-3 rounded-xl bg-slate-50 p-4 border border-slate-200 text-xs">
              <div><span className="text-slate-500">Institution:</span> <strong className="block text-slate-900">{detailApp.institution_name}</strong></div>
              <div><span className="text-slate-500">Type:</span> <strong className="block capitalize text-slate-900">{detailApp.institution_type}</strong></div>
              <div><span className="text-slate-500">Workspace URL:</span> <strong className="block text-blue-600">/app/{detailApp.slug}</strong></div>
              <div><span className="text-slate-500">Owner / Principal:</span> <strong className="block text-slate-900">{detailApp.owner_name}</strong></div>
              <div><span className="text-slate-500">Email:</span> <strong className="block text-slate-900">{detailApp.email}</strong></div>
              <div><span className="text-slate-500">Phone:</span> <strong className="block text-slate-900">{detailApp.phone}</strong></div>
              <div><span className="text-slate-500">City:</span> <strong className="block text-slate-900">{detailApp.city || '—'}</strong></div>
              <div><span className="text-slate-500">Est. Students:</span> <strong className="block text-slate-900">{detailApp.estimated_students || '—'}</strong></div>
            </div>

            <div className="border-t border-slate-100 pt-3 space-y-3">
              <p className="text-xs font-bold uppercase text-slate-700">Set Custom Subscription Fee &amp; Notes</p>
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-xs font-semibold text-slate-700">Subscription Fee (PKR)</label>
                  <input
                    type="number"
                    min={0}
                    value={customFeePkr}
                    onChange={(e) => setCustomFeePkr(Number(e.target.value))}
                    className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700">Billing Cycle</label>
                  <select
                    value={billingCycle}
                    onChange={(e) => setBillingCycle(e.target.value as 'monthly' | 'yearly')}
                    className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                  >
                    <option value="monthly">Monthly</option>
                    <option value="yearly">Yearly</option>
                  </select>
                </div>
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700">Internal Notes</label>
                <textarea
                  rows={2}
                  value={notes}
                  onChange={(e) => setNotes(e.target.value)}
                  className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                  placeholder="Agreed PKR fee, onboarding notes..."
                />
              </div>
              <button
                type="button"
                onClick={() => {
                  setApps((prev) =>
                    prev.map((a) =>
                      a.id === detailApp.id
                        ? { ...a, custom_fee_pkr: customFeePkr, billing_cycle: billingCycle, internal_notes: notes }
                        : a,
                    ),
                  );
                  showToast('success', 'Details Saved', `Updated fee (PKR ${customFeePkr.toLocaleString()}) & notes.`);
                  setDetailApp(null);
                }}
                className="w-full rounded-xl bg-blue-600 py-2.5 text-xs font-semibold text-white hover:bg-blue-700"
              >
                Save Institution Fee &amp; Notes
              </button>
            </div>
          </div>
        )}
      </AnimatedModal>

      <ConfirmDialog
        open={!!actionTarget}
        onClose={() => setActionTarget(null)}
        onConfirm={handleConfirm}
        title={actionTarget?.type === 'approve' ? 'Approve Application & Start Trial' : 'Reject Application'}
        description={
          actionTarget?.type === 'approve'
            ? `Approve ${actionTarget?.name}? This creates their isolated workspace and starts a 7-day free trial.`
            : `Reject ${actionTarget?.name}? Provide a clear rejection reason below.`
        }
        confirmLabel={actionTarget?.type === 'approve' ? 'Approve & Activate Trial' : 'Reject Application'}
        variant={actionTarget?.type === 'reject' ? 'danger' : 'primary'}
      >
        {actionTarget?.type === 'reject' && (
          <textarea
            value={reason}
            onChange={(e) => setReason(e.target.value)}
            rows={3}
            placeholder="Rejection reason (required)..."
            className="w-full rounded-xl border border-slate-300 p-2.5 text-sm focus:border-rose-500 focus:outline-none"
          />
        )}
        <input
          value={notes}
          onChange={(e) => setNotes(e.target.value)}
          placeholder="Internal Super Admin notes (optional)..."
          className="w-full rounded-xl border border-slate-300 p-2.5 text-sm focus:border-blue-500 focus:outline-none"
        />
      </ConfirmDialog>
    </div>
  );
};

interface PlanItem {
  id: number;
  name: string;
  slug: string;
  description: string;
  max_students: number;
  max_staff: number;
  max_branches: number;
  storage_limit_mb: number;
  price_monthly_pkr: number;
  price_yearly_pkr: number;
  features_json: string[];
}

export const InstitutionsAndSubscriptionsPage: React.FC<{ mode: 'institutions' | 'subscriptions' | 'plans' }> = ({ mode }) => {
  const { showToast } = useToast();
  const [institutions, setInstitutions] = useState<typeof MOCK_INSTITUTIONS>(() => {
    const saved = localStorage.getItem('erp_institutions_state');
    return saved ? JSON.parse(saved) : MOCK_INSTITUTIONS;
  });
  const [selectedInst, setSelectedInst] = useState<typeof MOCK_INSTITUTIONS[number] | null>(null);
  const [editFee, setEditFee] = useState(0);
  const [editCycle, setEditCycle] = useState<'monthly' | 'yearly'>('monthly');
  const [editNotes, setEditNotes] = useState('');

  const [plans, setPlans] = useLiveModuleState<PlanItem[]>(
    'super_admin',
    'plans',
    DEFAULT_PUBLIC_PLANS.map((p, i) => ({
      ...p,
      price_monthly_pkr: [2500, 5000, 9000, 15000][i] ?? 2500,
      price_yearly_pkr: [25000, 50000, 90000, 150000][i] ?? 25000,
      storage_limit_mb: [1024, 2048, 5120, 20480][i] ?? 1024,
    })),
  );
  const [planModalOpen, setPlanModalOpen] = useState(false);
  const [editingPlanId, setEditingPlanId] = useState<number | null>(null);
  const [planForm, setPlanForm] = useState({
    name: '',
    description: '',
    price_monthly_pkr: 3000,
    price_yearly_pkr: 30000,
    max_students: 200,
    max_staff: 30,
    max_branches: 1,
    storage_limit_mb: 1024,
    featuresText: '7-Step Student Registration\nPKR Fee Ledger\nAttendance & Results',
  });

  const syncInstitutions = (updater: (prev: typeof MOCK_INSTITUTIONS) => typeof MOCK_INSTITUTIONS) => {
    setInstitutions((prev) => {
      const next = updater(prev);
      localStorage.setItem('erp_institutions_state', JSON.stringify(next));
      return next;
    });
  };

  const openDetailModal = (r: typeof MOCK_INSTITUTIONS[number]) => {
    setSelectedInst(r);
    setEditFee(r.custom_fee_pkr);
    setEditCycle((r.billing_cycle as 'monthly' | 'yearly') || 'monthly');
    setEditNotes(r.notes || '');
  };

  const openNewPlanModal = () => {
    setEditingPlanId(null);
    setPlanForm({
      name: '',
      description: '',
      price_monthly_pkr: 3000,
      price_yearly_pkr: 30000,
      max_students: 200,
      max_staff: 30,
      max_branches: 1,
      storage_limit_mb: 1024,
      featuresText: '7-Step Student Registration\nPKR Fee Ledger\nAttendance & Results',
    });
    setPlanModalOpen(true);
  };

  const openEditPlanModal = (p: PlanItem) => {
    setEditingPlanId(p.id);
    setPlanForm({
      name: p.name,
      description: p.description,
      price_monthly_pkr: p.price_monthly_pkr,
      price_yearly_pkr: p.price_yearly_pkr,
      max_students: p.max_students,
      max_staff: p.max_staff,
      max_branches: p.max_branches,
      storage_limit_mb: p.storage_limit_mb,
      featuresText: (p.features_json ?? []).join('\n'),
    });
    setPlanModalOpen(true);
  };

  const handleSavePlan = (e: React.FormEvent) => {
    e.preventDefault();
    const features = planForm.featuresText.split('\n').map((s) => s.trim()).filter(Boolean);
    if (editingPlanId) {
      apiClient.patch(`/super-admin/plans/${editingPlanId}`, { ...planForm, features_json: features }).catch(() => {});
      setPlans((prev) =>
        prev.map((p) => (p.id === editingPlanId ? { ...p, ...planForm, features_json: features } : p)),
      );
      showToast('success', 'Plan Updated', `${planForm.name} saved.`);
    } else {
      apiClient.post('/super-admin/plans', { ...planForm, slug: planForm.name.toLowerCase().replace(/\s+/g, '-'), features_json: features }).catch(() => {});
      setPlans((prev) => [
        ...prev,
        {
          id: Date.now(),
          name: planForm.name,
          slug: planForm.name.toLowerCase().replace(/\s+/g, '-'),
          description: planForm.description,
          price_monthly_pkr: planForm.price_monthly_pkr,
          price_yearly_pkr: planForm.price_yearly_pkr,
          max_students: planForm.max_students,
          max_staff: planForm.max_staff,
          max_branches: planForm.max_branches,
          storage_limit_mb: planForm.storage_limit_mb,
          features_json: features,
        },
      ]);
      showToast('success', 'Plan Created', `${planForm.name} added to plans.`);
    }
    setPlanModalOpen(false);
  };

  if (mode === 'plans') {
    return (
      <div className="space-y-5">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h1 className="font-display text-2xl font-bold text-slate-900">Subscription Plans (Internal PKR)</h1>
            <p className="text-sm text-slate-500">Create new plans or edit existing limits and PKR pricing.</p>
          </div>
          <button
            type="button"
            onClick={openNewPlanModal}
            className="inline-flex items-center gap-1.5 rounded-xl bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700"
          >
            <Plus className="h-4 w-4" /> Create New Plan
          </button>
        </div>

        <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-4">
          {plans.map((p) => (
            <div key={p.id} className="flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
              <div>
                <div className="flex items-start justify-between gap-2">
                  <h3 className="font-display text-lg font-bold text-slate-900">{p.name}</h3>
                  <button
                    type="button"
                    onClick={() => openEditPlanModal(p)}
                    className="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                  >
                    <Pencil className="h-3 w-3" /> Edit
                  </button>
                </div>
                <p className="mt-1 text-2xl font-extrabold text-blue-600">Rs. {p.price_monthly_pkr.toLocaleString()}/mo</p>
                <p className="text-xs text-slate-500">Rs. {p.price_yearly_pkr.toLocaleString()}/year</p>
                <div className="mt-4 space-y-1 text-xs text-slate-700 border-t border-slate-100 pt-3">
                  <p>Max Students: <strong>{p.max_students}</strong></p>
                  <p>Max Staff: <strong>{p.max_staff}</strong></p>
                  <p>Max Branches: <strong>{p.max_branches}</strong></p>
                  <p>Storage: <strong>{p.storage_limit_mb} MB</strong></p>
                </div>
              </div>
            </div>
          ))}
        </div>

        <AnimatedModal open={planModalOpen} onClose={() => setPlanModalOpen(false)} title={editingPlanId ? 'Edit Subscription Plan' : 'Create Subscription Plan'}>
          <form onSubmit={handleSavePlan} className="space-y-3 text-sm">
            <div>
              <label className="block text-xs font-semibold text-slate-700">Plan Name *</label>
              <input required value={planForm.name} onChange={(e) => setPlanForm({ ...planForm, name: e.target.value })} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2" />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700">Description</label>
              <input value={planForm.description} onChange={(e) => setPlanForm({ ...planForm, description: e.target.value })} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2" />
            </div>
            <div className="grid grid-cols-2 gap-3">
              <div>
                <label className="block text-xs font-semibold text-slate-700">Monthly Price (PKR)</label>
                <input type="number" min={0} value={planForm.price_monthly_pkr} onChange={(e) => setPlanForm({ ...planForm, price_monthly_pkr: Number(e.target.value) })} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2" />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700">Yearly Price (PKR)</label>
                <input type="number" min={0} value={planForm.price_yearly_pkr} onChange={(e) => setPlanForm({ ...planForm, price_yearly_pkr: Number(e.target.value) })} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2" />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700">Max Students</label>
                <input type="number" min={1} value={planForm.max_students} onChange={(e) => setPlanForm({ ...planForm, max_students: Number(e.target.value) })} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2" />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700">Max Branches</label>
                <input type="number" min={1} value={planForm.max_branches} onChange={(e) => setPlanForm({ ...planForm, max_branches: Number(e.target.value) })} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2" />
              </div>
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700">Features (one per line)</label>
              <textarea rows={3} value={planForm.featuresText} onChange={(e) => setPlanForm({ ...planForm, featuresText: e.target.value })} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-xs" />
            </div>
            <button type="submit" className="w-full rounded-xl bg-blue-600 py-2.5 text-xs font-semibold text-white hover:bg-blue-700">
              {editingPlanId ? 'Save Plan Changes' : 'Create Plan'}
            </button>
          </form>
        </AnimatedModal>
      </div>
    );
  }

  const columns: Column<typeof MOCK_INSTITUTIONS[number]>[] = [
    {
      key: 'name',
      header: 'Institution',
      sortable: true,
      sortValue: (r) => r.name,
      render: (r) => (
        <button type="button" onClick={() => openDetailModal(r)} className="text-left group max-w-[220px]">
          <p className="font-semibold text-slate-900 group-hover:text-blue-600 truncate">{r.name}</p>
          <p className="text-xs text-slate-500 truncate">/app/{r.slug} • {r.branches_count} branch(es)</p>
        </button>
      ),
    },
    { key: 'custom_fee_pkr', header: 'Subscription Fee', render: (r) => <span className="whitespace-nowrap font-semibold text-slate-800">PKR {r.custom_fee_pkr.toLocaleString()} / {r.billing_cycle}</span> },
    {
      key: 'subscription_status',
      header: 'Subscription State',
      render: (r) => (
        <span
          className={`inline-block whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold ${
            r.subscription_status === 'active'
              ? 'bg-emerald-100 text-emerald-700'
              : r.subscription_status === 'trial'
              ? 'bg-blue-100 text-blue-700'
              : r.subscription_status === 'grace_period'
              ? 'bg-amber-100 text-amber-700'
              : 'bg-rose-100 text-rose-700'
          }`}
        >
          {r.subscription_status}
        </span>
      ),
    },
    { key: 'ends_at', header: 'Expiry Date', render: (r) => <span className="whitespace-nowrap">{r.ends_at}</span> },
    {
      key: 'actions',
      header: 'Lifecycle Actions',
      render: (r) => (
        <div className="flex items-center gap-1.5 whitespace-nowrap">
          <button
            type="button"
            onClick={() => openDetailModal(r)}
            className="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-50"
          >
            <Eye className="h-3 w-3" /> Details
          </button>
          <button
            type="button"
            onClick={() => {
              syncInstitutions((prev) =>
                prev.map((item) => (item.id === r.id ? { ...item, subscription_status: 'active' } : item)),
              );
              showToast('success', 'Subscription Extended', `${r.name} restored to active (+30 days).`);
            }}
            className="inline-flex items-center gap-1 rounded-lg bg-blue-50 px-2.5 py-1 text-xs font-semibold text-blue-700 hover:bg-blue-100"
          >
            <RefreshCw className="h-3 w-3" /> +30d
          </button>
          <button
            type="button"
            onClick={() => {
              syncInstitutions((prev) =>
                prev.map((item) => (item.id === r.id ? { ...item, subscription_status: 'read_only' } : item)),
              );
              showToast('info', 'Trial / Plan Expired', `${r.name} is now locked in Read-Only mode.`);
            }}
            className="inline-flex items-center gap-1 rounded-lg bg-rose-50 px-2.5 py-1 text-xs font-semibold text-rose-700 hover:bg-rose-100"
          >
            <Lock className="h-3 w-3" /> Expire (Read-Only)
          </button>
          <button
            type="button"
            onClick={() => {
              syncInstitutions((prev) =>
                prev.map((item) =>
                  item.id === r.id ? { ...item, status: item.status === 'active' ? 'suspended' : 'active' } : item,
                ),
              );
              showToast('info', 'Status Updated', `${r.name} status toggled.`);
            }}
            className="inline-flex items-center gap-1 rounded-lg bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-200"
          >
            <Ban className="h-3 w-3" /> {r.status === 'active' ? 'Suspend' : 'Reactivate'}
          </button>
          <button
            type="button"
            onClick={() => setDataTarget(r)}
            className="inline-flex items-center gap-1 rounded-lg border border-amber-200 bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-800 hover:bg-amber-100"
          >
            <Database className="h-3 w-3" /> Data / Backup
          </button>
        </div>
      ),
    },
  ];

  const [dataTarget, setDataTarget] = useState<typeof MOCK_INSTITUTIONS[number] | null>(null);
  const [backups, setBackups] = useState<any[]>(() => {
    try {
      return JSON.parse(localStorage.getItem('erp_tenant_backups') || '[]');
    } catch {
      return [];
    }
  });

  const refreshBackups = () => {
    apiClient
      .get('/super-admin/backups')
      .then((res) => {
        if (Array.isArray(res.data?.data)) {
          setBackups(res.data.data);
          localStorage.setItem('erp_tenant_backups', JSON.stringify(res.data.data));
        }
      })
      .catch(() => {});
  };

  useEffect(() => {
    if (mode === 'institutions') refreshBackups();
  }, [mode]);

  const downloadSnapshotFile = (slug: string, snapshot: any) => {
    const blob = new Blob([JSON.stringify(snapshot, null, 2)], { type: 'application/json' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `taleemerp-backup-${slug}-${new Date().toISOString().slice(0, 10)}.json`;
    a.click();
    URL.revokeObjectURL(url);
  };

  const handleBackupOnly = async (inst: typeof MOCK_INSTITUTIONS[number]) => {
    const res = await apiClient.post(`/super-admin/institutions/${inst.slug}/backup`).catch(() => null);
    const snapshot = res?.data?.snapshot ?? {
      version: '1.0',
      exported_at: new Date().toISOString(),
      institution_slug: inst.slug,
      institution: inst,
      subscription_payments: JSON.parse(localStorage.getItem('erp_submitted_payments') || '[]').filter(
        (p: any) => p.institution_slug === inst.slug,
      ),
    };
    const backupRow = res?.data?.data ?? {
      id: Date.now(),
      institution_slug: inst.slug,
      institution_name: inst.name,
      backup_type: 'manual',
      snapshot_json: JSON.stringify(snapshot),
      created_at: new Date().toISOString(),
    };
    const nextBackups = [backupRow, ...backups];
    setBackups(nextBackups);
    localStorage.setItem('erp_tenant_backups', JSON.stringify(nextBackups));
    downloadSnapshotFile(inst.slug, snapshot);
    showToast('success', 'Backup Created', `Saved & downloaded backup for ${inst.name}.`);
    setDataTarget(null);
  };

  const handleRemoveInstitutionData = async (inst: typeof MOCK_INSTITUTIONS[number], createBackup: boolean) => {
    await apiClient
      .delete(`/super-admin/institutions/${inst.slug}/data`, { data: { create_backup: createBackup } })
      .catch(() => {});

    if (createBackup) {
      const snapshot = {
        version: '1.0',
        exported_at: new Date().toISOString(),
        institution_slug: inst.slug,
        institution: inst,
        subscription_payments: JSON.parse(localStorage.getItem('erp_submitted_payments') || '[]').filter(
          (p: any) => p.institution_slug === inst.slug,
        ),
      };
      const localRow = {
        id: Date.now(),
        institution_slug: inst.slug,
        institution_name: inst.name,
        backup_type: 'pre_delete',
        snapshot_json: JSON.stringify(snapshot),
        created_at: new Date().toISOString(),
      };
      const nextBackups = [localRow, ...backups];
      setBackups(nextBackups);
      localStorage.setItem('erp_tenant_backups', JSON.stringify(nextBackups));
      refreshBackups();
    }

    syncInstitutions((prev) => prev.filter((item) => item.slug !== inst.slug));
    const remainingPayments = JSON.parse(localStorage.getItem('erp_submitted_payments') || '[]').filter(
      (p: any) => p.institution_slug !== inst.slug,
    );
    localStorage.setItem('erp_submitted_payments', JSON.stringify(remainingPayments));

    showToast(
      createBackup ? 'success' : 'info',
      createBackup ? 'Backed Up & Data Removed' : 'Institution Data Deleted',
      createBackup
        ? `${inst.name} archived to Tenant Backups and removed from active database.`
        : `${inst.name} permanently deleted without backup.`,
    );
    setDataTarget(null);
  };

  const handleRestoreBackup = async (b: any) => {
    const snapshot = typeof b.snapshot_json === 'string' ? JSON.parse(b.snapshot_json) : b.snapshot_json;
    await apiClient
      .post(`/super-admin/institutions/${b.institution_slug}/restore`, { backup_id: b.id, snapshot })
      .catch(() => {});
    if (snapshot?.institution) {
      syncInstitutions((prev) => {
        const exists = prev.some((i) => i.slug === b.institution_slug);
        return exists ? prev : [snapshot.institution, ...prev];
      });
    }
    showToast('success', 'Institution Restored', `${b.institution_name} restored to active database.`);
  };

  const handleDeleteBackup = async (id: number) => {
    await apiClient.delete(`/super-admin/backups/${id}`).catch(() => {});
    const next = backups.filter((b) => b.id !== id);
    setBackups(next);
    localStorage.setItem('erp_tenant_backups', JSON.stringify(next));
    showToast('info', 'Backup Deleted', 'Archived backup permanently removed.');
  };

  const [submittedPayments, setSubmittedPayments] = useState<any[]>(() => {
    try {
      return JSON.parse(localStorage.getItem('erp_submitted_payments') || '[]');
    } catch {
      return [];
    }
  });

  useEffect(() => {
    if (mode !== 'subscriptions') return;
    apiClient
      .get('/super-admin/payments')
      .then((res) => {
        const rows = res.data?.data;
        if (Array.isArray(rows) && rows.length > 0) {
          setSubmittedPayments(rows);
        }
      })
      .catch(() => {});
  }, [mode]);

  const handleSubmittedDecision = async (id: number, decision: 'approved' | 'rejected', targetSlug?: string) => {
    if (decision === 'approved') {
      await apiClient.post(`/super-admin/payments/${id}/approve`).catch(() => {});
    } else {
      await apiClient.post(`/super-admin/payments/${id}/reject`, { rejection_reason: 'Rejected by Super Admin' }).catch(() => {});
    }
    const updated = submittedPayments.map((p) => (p.id === id ? { ...p, status: decision } : p));
    setSubmittedPayments(updated);
    localStorage.setItem('erp_submitted_payments', JSON.stringify(updated));
    if (decision === 'approved' && targetSlug) {
      syncInstitutions((prev) =>
        prev.map((item) => (item.slug === targetSlug ? { ...item, subscription_status: 'active' } : item)),
      );
    }
    showToast(
      decision === 'approved' ? 'success' : 'info',
      decision === 'approved' ? 'Subscription Payment Approved' : 'Subscription Payment Rejected',
      decision === 'approved' ? 'Institution subscription is now active.' : 'Payment marked rejected.',
    );
  };

  return (
    <div className="space-y-5">
      <div>
        <h1 className="font-display text-2xl font-bold text-slate-900">
          {mode === 'subscriptions' ? 'Subscriptions & Lifecycle' : 'Registered Institutions'}
        </h1>
        <p className="text-sm text-slate-500">
          Click any institution to view details, customize PKR fees, extend +30d, or expire trial into Read-Only mode.
        </p>
      </div>

      {mode === 'subscriptions' && submittedPayments.length > 0 && (
        <div className="rounded-2xl border border-amber-200 bg-amber-50/70 p-4 space-y-3">
          <div className="flex items-center justify-between">
            <h2 className="font-display text-sm font-bold text-slate-900">
              Submitted Subscription Fee Requests ({submittedPayments.filter((p) => p.status === 'pending').length} Pending Review)
            </h2>
          </div>
          <div className="space-y-2">
            {submittedPayments.map((p) => (
              <div
                key={p.id}
                className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-white px-4 py-3 text-xs"
              >
                <div>
                  <p className="font-semibold text-slate-900">
                    {p.institution_name || p.institution_slug || 'Institution'} — {p.plan_name} ({p.billing_cycle})
                  </p>
                  <p className="text-slate-500">
                    PKR {Number(p.amount ?? p.amount_pkr ?? 0).toLocaleString()} • {String(p.payment_method).toUpperCase()} • Ref: {p.transaction_ref}
                    {p.receipt_name ? ` • Receipt: ${p.receipt_name}` : ''}
                  </p>
                </div>
                <div className="flex items-center gap-2">
                  <span
                    className={`rounded-full px-2.5 py-0.5 font-semibold capitalize ${
                      p.status === 'approved'
                        ? 'bg-emerald-100 text-emerald-700'
                        : p.status === 'rejected'
                        ? 'bg-rose-100 text-rose-700'
                        : 'bg-amber-100 text-amber-700'
                    }`}
                  >
                    {p.status === 'pending' ? 'Under Review' : p.status}
                  </span>
                  {p.status === 'pending' && (
                    <>
                      <button
                        type="button"
                        onClick={() => handleSubmittedDecision(p.id, 'approved', p.institution_slug || p.slug)}
                        className="rounded-lg bg-emerald-600 px-2.5 py-1 font-semibold text-white hover:bg-emerald-700"
                      >
                        Approve &amp; Activate
                      </button>
                      <button
                        type="button"
                        onClick={() => handleSubmittedDecision(p.id, 'rejected', p.institution_slug || p.slug)}
                        className="rounded-lg bg-rose-50 px-2.5 py-1 font-semibold text-rose-700 hover:bg-rose-100"
                      >
                        Reject
                      </button>
                    </>
                  )}
                </div>
              </div>
            ))}
          </div>
        </div>
      )}

      <DataTable
        data={institutions}
        columns={columns}
        searchPlaceholder="Search institution or slug..."
        searchFilter={(r, q) => r.name.toLowerCase().includes(q) || r.slug.toLowerCase().includes(q)}
      />

      <AnimatedModal open={!!selectedInst} onClose={() => setSelectedInst(null)} title="Institution Details & Subscription Billing">
        {selectedInst && (
          <div className="space-y-4 text-sm">
            <div className="grid grid-cols-2 gap-3 rounded-xl bg-slate-50 p-4 border border-slate-200 text-xs">
              <div><span className="text-slate-500">Institution:</span> <strong className="block text-slate-900">{selectedInst.name}</strong></div>
              <div><span className="text-slate-500">Type:</span> <strong className="block capitalize text-slate-900">{selectedInst.type}</strong></div>
              <div><span className="text-slate-500">Workspace URL:</span> <strong className="block text-blue-600">/app/{selectedInst.slug}</strong></div>
              <div><span className="text-slate-500">Owner / Principal:</span> <strong className="block text-slate-900">{selectedInst.owner_name}</strong></div>
              <div><span className="text-slate-500">Email:</span> <strong className="block text-slate-900">{selectedInst.email}</strong></div>
              <div><span className="text-slate-500">Phone:</span> <strong className="block text-slate-900">{selectedInst.phone}</strong></div>
              <div><span className="text-slate-500">City:</span> <strong className="block text-slate-900">{selectedInst.city}</strong></div>
              <div><span className="text-slate-500">Est. Students:</span> <strong className="block text-slate-900">{selectedInst.estimated_students}</strong></div>
            </div>

            <div className="border-t border-slate-100 pt-3 space-y-3">
              <p className="text-xs font-bold uppercase text-slate-700">Add / Update Subscription Fee &amp; Billing</p>
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-xs font-semibold text-slate-700">Subscription Fee (PKR)</label>
                  <input
                    type="number"
                    min={0}
                    value={editFee}
                    onChange={(e) => setEditFee(Number(e.target.value))}
                    className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700">Billing Cycle</label>
                  <select
                    value={editCycle}
                    onChange={(e) => setEditCycle(e.target.value as 'monthly' | 'yearly')}
                    className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                  >
                    <option value="monthly">Monthly</option>
                    <option value="yearly">Yearly</option>
                  </select>
                </div>
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700">Super Admin Notes / Custom Terms</label>
                <textarea
                  rows={2}
                  value={editNotes}
                  onChange={(e) => setEditNotes(e.target.value)}
                  className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                />
              </div>
              <button
                type="button"
                onClick={() => {
                  apiClient.patch(`/super-admin/institutions/${selectedInst.id}/billing`, {
                    billing_cycle: editCycle,
                    custom_fee_pkr: editFee,
                    notes: editNotes,
                  }).catch(() => {});
                  syncInstitutions((prev) =>
                    prev.map((item) =>
                      item.id === selectedInst.id
                        ? { ...item, custom_fee_pkr: editFee, billing_cycle: editCycle, notes: editNotes }
                        : item,
                    ),
                  );
                  showToast('success', 'Institution Updated', `Saved PKR ${editFee.toLocaleString()} (${editCycle}) for ${selectedInst.name}.`);
                  setSelectedInst(null);
                }}
                className="w-full rounded-xl bg-blue-600 py-2.5 text-xs font-semibold text-white hover:bg-blue-700"
              >
                Save Subscription Fee &amp; Details
              </button>
            </div>
          </div>
        )}
      </AnimatedModal>

      {mode === 'institutions' && (
        <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm space-y-3">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <div>
              <h2 className="font-display text-base font-bold text-slate-900">
                Saved Tenant Backups ({backups.length}) — Restore Returning Schools
              </h2>
              <p className="text-xs text-slate-500">
                When an institution leaves and its active data is removed, pre-delete backups stay here so you can restore them anytime if they return.
              </p>
            </div>
          </div>
          {backups.length === 0 ? (
            <p className="text-xs text-slate-400">No tenant backups archived yet. Use &ldquo;Data / Backup&rdquo; on any institution above.</p>
          ) : (
            <div className="space-y-2">
              {backups.map((b) => (
                <div
                  key={b.id}
                  className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-xs"
                >
                  <div>
                    <p className="font-semibold text-slate-900">
                      {b.institution_name} <span className="text-slate-500">(/app/{b.institution_slug})</span>
                    </p>
                    <p className="text-slate-500">
                      Type: <span className="font-semibold capitalize">{String(b.backup_type || 'manual').replace('_', ' ')}</span> • Saved:{' '}
                      {String(b.created_at || '').slice(0, 10)}
                    </p>
                  </div>
                  <div className="flex flex-wrap items-center gap-2">
                    <button
                      type="button"
                      onClick={() => {
                        const snap = typeof b.snapshot_json === 'string' ? JSON.parse(b.snapshot_json) : b.snapshot_json;
                        downloadSnapshotFile(b.institution_slug, snap);
                      }}
                      className="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1 font-semibold text-slate-700 hover:bg-slate-100"
                    >
                      <Download className="h-3.5 w-3.5" /> Download JSON
                    </button>
                    <button
                      type="button"
                      onClick={() => handleRestoreBackup(b)}
                      className="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-2.5 py-1 font-semibold text-white hover:bg-emerald-700"
                    >
                      <RotateCcw className="h-3.5 w-3.5" /> Restore Data
                    </button>
                    <button
                      type="button"
                      onClick={() => handleDeleteBackup(b.id)}
                      className="inline-flex items-center gap-1 rounded-lg bg-rose-50 px-2.5 py-1 font-semibold text-rose-700 hover:bg-rose-100"
                    >
                      <Trash2 className="h-3.5 w-3.5" /> Delete
                    </button>
                  </div>
                </div>
              ))}
            </div>
          )}
        </div>
      )}

      <AnimatedModal open={!!dataTarget} onClose={() => setDataTarget(null)} title="Institution Backup &amp; Data Removal">
        {dataTarget && (
          <div className="space-y-4 text-sm">
            <div className="rounded-xl bg-slate-50 p-3.5 border border-slate-200 text-xs">
              <p className="font-bold text-slate-900">{dataTarget.name}</p>
              <p className="text-slate-500">Workspace: /app/{dataTarget.slug} • Owner: {dataTarget.owner_name}</p>
            </div>
            <p className="text-xs text-slate-600">
              Choose whether to back up this institution&apos;s data for future restoration, or remove its active data from the database.
            </p>
            <div className="space-y-2.5">
              <button
                type="button"
                onClick={() => handleBackupOnly(dataTarget)}
                className="flex w-full items-center justify-center gap-2 rounded-xl border border-blue-200 bg-blue-50 py-2.5 text-xs font-semibold text-blue-700 hover:bg-blue-100"
              >
                <Download className="h-4 w-4" /> Create &amp; Download Backup Only (Keep Active)
              </button>
              <button
                type="button"
                onClick={() => handleRemoveInstitutionData(dataTarget, true)}
                className="flex w-full items-center justify-center gap-2 rounded-xl bg-amber-500 py-2.5 text-xs font-semibold text-white hover:bg-amber-600"
              >
                <Database className="h-4 w-4" /> Backup &amp; Remove Active Data (Can Restore Later)
              </button>
              <button
                type="button"
                onClick={() => handleRemoveInstitutionData(dataTarget, false)}
                className="flex w-full items-center justify-center gap-2 rounded-xl bg-rose-600 py-2.5 text-xs font-semibold text-white hover:bg-rose-700"
              >
                <Trash2 className="h-4 w-4" /> Delete Permanently Without Backup
              </button>
            </div>
          </div>
        )}
      </AnimatedModal>
    </div>
  );
};
