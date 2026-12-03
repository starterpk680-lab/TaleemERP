import React, { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { CheckCircle2, AlertCircle, Loader2, Building2 } from 'lucide-react';
import { PublicLayout } from '../../components/layout/PublicLayout';
import { apiClient } from '../../api/client';
import { usePublicCms } from '../../hooks/usePublicCms';
import { useToast } from '../../context/ToastContext';

function toSlug(val: string): string {
  return val
    .toLowerCase()
    .trim()
    .replace(/[^a-z0-9\s-]/g, '')
    .replace(/\s+/g, '-')
    .replace(/-+/g, '-');
}

const KNOWN_REGISTERED_EMAILS = [
  'admin@trafiloop.org',
  'school@example.com',
  'tariq@alfajar.pk',
  'salman@scholars.pk',
  'ayesha@citygrammar.pk',
];

export const RegisterInstitutionPage: React.FC = () => {
  const { data: cms } = usePublicCms();
  const { showToast } = useToast();

  const [form, setForm] = useState({
    institution_name: '',
    slug: '',
    institution_type: 'school',
    owner_name: '',
    email: '',
    phone: '',
    city: '',
    estimated_students: '',
    requested_plan_id: '',
  });
  const [slugEdited, setSlugEdited] = useState(false);
  const [slugStatus, setSlugStatus] = useState<{ checking: boolean; available?: boolean; message?: string }>({
    checking: false,
  });
  const [submitting, setSubmitting] = useState(false);
  const [alreadyRegisteredAlert, setAlreadyRegisteredAlert] = useState(false);
  const [submittedApp, setSubmittedApp] = useState<{ slug: string } | null>(null);

  useEffect(() => {
    if (!form.slug || form.slug.length < 3) {
      setSlugStatus({ checking: false });
      return;
    }

    const timer = setTimeout(async () => {
      setSlugStatus({ checking: true });
      try {
        const res = await apiClient.get<{ available: boolean; message: string }>(
          `/public/check-slug?slug=${encodeURIComponent(form.slug)}`,
        );
        setSlugStatus({ checking: false, available: res.data.available, message: res.data.message });
      } catch {
        setSlugStatus({ checking: false, available: true, message: 'URL format valid (will verify on server).' });
      }
    }, 350);

    return () => clearTimeout(timer);
  }, [form.slug]);

  const handleNameChange = (name: string) => {
    setForm((prev) => ({
      ...prev,
      institution_name: name,
      slug: slugEdited ? prev.slug : toSlug(name),
    }));
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setAlreadyRegisteredAlert(false);

    const emailNormalized = form.email.trim().toLowerCase();
    const localApps: any[] = JSON.parse(localStorage.getItem('erp_submitted_applications') || '[]');
    const localDuplicate =
      KNOWN_REGISTERED_EMAILS.includes(emailNormalized) ||
      localApps.some((a) => (a.email || '').toLowerCase() === emailNormalized);

    if (localDuplicate) {
      setAlreadyRegisteredAlert(true);
      showToast('info', 'Already Registered', 'This email is already registered with us.');
      return;
    }

    setSubmitting(true);
    try {
      const payload = {
        ...form,
        estimated_students: form.estimated_students ? Number(form.estimated_students) : null,
        requested_plan_id: form.requested_plan_id ? Number(form.requested_plan_id) : null,
      };
      const res = await apiClient.post('/public/applications', payload);
      const savedSlug = res.data.data.slug;
      localStorage.setItem(
        'erp_submitted_applications',
        JSON.stringify([
          {
            id: res.data.data.id ?? Date.now(),
            ...payload,
            slug: savedSlug,
            status: 'pending',
            created_at: new Date().toISOString().slice(0, 10),
          },
          ...localApps,
        ]),
      );
      setSubmittedApp({ slug: savedSlug });
      showToast('success', 'Application Submitted', 'Pending Super Admin review before 7-day trial activation.');
    } catch (err: any) {
      if (err?.response?.data?.code === 'ALREADY_REGISTERED') {
        setAlreadyRegisteredAlert(true);
        showToast('info', 'Already Registered', 'You are already registered with us.');
      } else if (!err?.response) {
        // Offline local preview save so Super Admin can inspect the full submitted form
        const newApp = {
          id: Date.now(),
          ...form,
          estimated_students: form.estimated_students ? Number(form.estimated_students) : 0,
          requested_plan_name: cms?.plans.find((p) => String(p.id) === form.requested_plan_id)?.name ?? 'Not Selected',
          status: 'pending',
          created_at: new Date().toISOString().slice(0, 10),
        };
        localStorage.setItem('erp_submitted_applications', JSON.stringify([newApp, ...localApps]));
        setSubmittedApp({ slug: form.slug });
        showToast('success', 'Application Submitted', 'Pending Super Admin review before 7-day trial activation.');
      } else {
        showToast('error', 'Application Error', err?.response?.data?.message || 'Could not submit application.');
      }
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <PublicLayout>
      <div className="mx-auto max-w-3xl px-4 py-14 sm:px-6 lg:px-8">
        <div className="rounded-2xl border border-slate-200 bg-white p-8 shadow-sm">
          <div className="flex items-center gap-3">
            <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-blue-600/10 text-blue-600">
              <Building2 className="h-5 w-5" />
            </div>
            <div>
              <h1 className="font-display text-2xl font-bold text-slate-900">Register Your Institution</h1>
              <p className="text-sm text-slate-600">
                Submit your application. Once approved by Super Admin, your 7-day free trial activates immediately.
              </p>
            </div>
          </div>

          {alreadyRegisteredAlert && (
            <div className="mt-6 rounded-2xl border border-amber-300 bg-amber-50 p-5">
              <div className="flex items-start gap-3">
                <AlertCircle className="mt-0.5 h-5 w-5 shrink-0 text-amber-600" />
                <div className="flex-1">
                  <h2 className="font-display text-sm font-bold text-amber-900">
                    You are already registered with us!
                  </h2>
                  <p className="mt-1 text-xs text-amber-800">
                    An account or application with <strong>{form.email}</strong> already exists. Please sign in to your workspace or contact our team for assistance.
                  </p>
                  <div className="mt-3 flex flex-wrap gap-2.5">
                    <Link
                      to="/login"
                      className="rounded-xl bg-blue-600 px-4 py-2 text-xs font-semibold text-white hover:bg-blue-700"
                    >
                      Go to Login
                    </Link>
                    <Link
                      to="/contact"
                      className="rounded-xl border border-amber-300 bg-white px-4 py-2 text-xs font-semibold text-amber-900 hover:bg-amber-100"
                    >
                      Contact With Us
                    </Link>
                  </div>
                </div>
              </div>
            </div>
          )}

          {submittedApp ? (
            <div className="mt-8 rounded-2xl border border-emerald-200 bg-emerald-50 p-6 text-center">
              <CheckCircle2 className="mx-auto h-12 w-12 text-emerald-600" />
              <h2 className="mt-3 font-display text-xl font-bold text-emerald-900">Application Pending Review</h2>
              <p className="mt-2 text-sm text-emerald-800">
                Your reserved workspace URL is{' '}
                <span className="font-semibold">yourdomain.store/app/{submittedApp.slug}</span>.
              </p>
              <p className="mt-1 text-xs text-emerald-700">
                You will be notified once Super Admin approves your application and starts your 7-day free trial.
              </p>
            </div>
          ) : (
            <form onSubmit={handleSubmit} className="mt-6 space-y-5">
              <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                  <label className="block text-xs font-semibold text-slate-700">Institution Name *</label>
                  <input
                    required
                    value={form.institution_name}
                    onChange={(e) => handleNameChange(e.target.value)}
                    className="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-600 focus:outline-none"
                    placeholder="e.g. Example Academy"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700">Institution Type *</label>
                  <select
                    value={form.institution_type}
                    onChange={(e) => setForm({ ...form, institution_type: e.target.value })}
                    className="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-600 focus:outline-none"
                  >
                    <option value="school">School</option>
                    <option value="academy">Private Academy</option>
                    <option value="coaching">Coaching Centre</option>
                    <option value="tuition">Tuition Centre</option>
                    <option value="institute">Educational Institute</option>
                  </select>
                </div>
              </div>

              <div>
                <label className="block text-xs font-semibold text-slate-700">Workspace URL Slug *</label>
                <div className="mt-1 flex items-center rounded-xl border border-slate-300 bg-slate-50 px-3">
                  <span className="text-xs font-medium text-slate-500 select-none">yourdomain.store/app/</span>
                  <input
                    required
                    value={form.slug}
                    onChange={(e) => {
                      setSlugEdited(true);
                      setForm({ ...form, slug: toSlug(e.target.value) });
                    }}
                    className="w-full bg-transparent py-2.5 pl-1 text-sm font-medium text-slate-900 focus:outline-none"
                    placeholder="your-institution-slug"
                  />
                </div>
                {slugStatus.checking && <p className="mt-1 text-xs text-slate-500">Checking availability...</p>}
                {!slugStatus.checking && slugStatus.message && (
                  <p
                    className={`mt-1 flex items-center gap-1 text-xs ${
                      slugStatus.available ? 'text-emerald-600' : 'text-rose-600'
                    }`}
                  >
                    {slugStatus.available ? <CheckCircle2 className="h-3.5 w-3.5" /> : <AlertCircle className="h-3.5 w-3.5" />}
                    {slugStatus.message}
                  </p>
                )}
              </div>

              <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                  <label className="block text-xs font-semibold text-slate-700">Owner / Principal Name *</label>
                  <input
                    required
                    value={form.owner_name}
                    onChange={(e) => setForm({ ...form, owner_name: e.target.value })}
                    placeholder="Enter owner name"
                    className="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-600 focus:outline-none"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700">Official Email *</label>
                  <input
                    required
                    type="email"
                    value={form.email}
                    onChange={(e) => {
                      setAlreadyRegisteredAlert(false);
                      setForm({ ...form, email: e.target.value });
                    }}
                    placeholder="name@example.com"
                    className="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-600 focus:outline-none"
                  />
                </div>
              </div>

              <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div>
                  <label className="block text-xs font-semibold text-slate-700">Phone / Mobile *</label>
                  <input
                    required
                    value={form.phone}
                    onChange={(e) => setForm({ ...form, phone: e.target.value })}
                    placeholder="03XX-XXXXXXX"
                    className="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-600 focus:outline-none"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700">City</label>
                  <input
                    value={form.city}
                    onChange={(e) => setForm({ ...form, city: e.target.value })}
                    placeholder="City"
                    className="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-600 focus:outline-none"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700">Est. Students</label>
                  <input
                    type="number"
                    min={1}
                    value={form.estimated_students}
                    onChange={(e) => setForm({ ...form, estimated_students: e.target.value })}
                    className="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-600 focus:outline-none"
                  />
                </div>
              </div>

              <div>
                <label className="block text-xs font-semibold text-slate-700">Preferred Plan (Contact for Quote)</label>
                <select
                  value={form.requested_plan_id}
                  onChange={(e) => setForm({ ...form, requested_plan_id: e.target.value })}
                  className="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-600 focus:outline-none"
                >
                  <option value="">Select a plan (optional)</option>
                  {(cms?.plans ?? []).map((p) => (
                    <option key={p.id} value={p.id}>
                      {p.name} (Up to {p.max_students} students, {p.max_branches} branch)
                    </option>
                  ))}
                </select>
              </div>

              <button
                type="submit"
                disabled={submitting || slugStatus.available === false}
                className="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-blue-600 to-violet-600 px-6 py-3 text-sm font-semibold text-white shadow-sm transition hover:opacity-95 disabled:opacity-60"
              >
                {submitting && <Loader2 className="h-4 w-4 animate-spin" />}
                Submit Institution Application
              </button>
            </form>
          )}
        </div>
      </div>
    </PublicLayout>
  );
};
