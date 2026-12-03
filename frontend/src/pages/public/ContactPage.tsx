import React, { useState } from 'react';
import { useSearchParams, Link } from 'react-router-dom';
import { Send, Loader2, CheckCircle2, ShieldCheck, Clock, CreditCard } from 'lucide-react';
import { PublicLayout } from '../../components/layout/PublicLayout';
import { apiClient } from '../../api/client';
import { useToast } from '../../context/ToastContext';

export const ContactPage: React.FC = () => {
  const [searchParams] = useSearchParams();
  const planSlug = searchParams.get('plan') ?? '';
  const { showToast } = useToast();

  const [form, setForm] = useState({
    name: '',
    email: '',
    phone: '',
    institution_name: '',
    requested_plan_slug: planSlug,
    subject: planSlug ? `Quote Request: ${planSlug.toUpperCase()} Plan` : '',
    message: '',
  });
  const [loading, setLoading] = useState(false);
  const [submitted, setSubmitted] = useState(false);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setLoading(true);
    try {
      await apiClient.post('/public/contact', form).catch(() => {});
      setSubmitted(true);
      showToast('success', 'Request Sent', 'Our team will contact you with your custom quote shortly.');
    } finally {
      setLoading(false);
    }
  };

  return (
    <PublicLayout>
      <section className="bg-gradient-to-br from-slate-950 via-blue-950 to-violet-950 py-14 text-white">
        <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
          <span className="inline-block rounded-full border border-cyan-400/30 bg-cyan-400/10 px-3.5 py-1 text-xs font-semibold text-cyan-300">
            Contact &amp; Quotes
          </span>
          <h1 className="mt-4 font-display text-3xl font-extrabold sm:text-4xl">
            Request a Custom PKR Quote or Live Demo
          </h1>
          <p className="mt-2 max-w-2xl text-sm text-slate-300 sm:text-base">
            Share your institution’s student count and branch requirements. We’ll prepare a tailored PKR plan and help you get started.
          </p>
        </div>
      </section>

      <section className="py-14 bg-slate-50">
        <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 grid grid-cols-1 gap-8 lg:grid-cols-12">
          {/* Left Info Column */}
          <div className="lg:col-span-5 space-y-4">
            <div className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm space-y-4">
              <div className="flex items-start gap-3">
                <Clock className="mt-0.5 h-5 w-5 shrink-0 text-blue-600" />
                <div>
                  <h2 className="font-display text-sm font-bold text-slate-900">7-Day Free Trial After Approval</h2>
                  <p className="mt-1 text-xs text-slate-600">Submit your institution application and start testing every module after Super Admin review.</p>
                </div>
              </div>
              <div className="flex items-start gap-3">
                <CreditCard className="mt-0.5 h-5 w-5 shrink-0 text-violet-600" />
                <div>
                  <h2 className="font-display text-sm font-bold text-slate-900">Easy Local PKR Payments</h2>
                  <p className="mt-1 text-xs text-slate-600">Pay monthly or annually via JazzCash, Easypaisa, or Bank Transfer with fast verification.</p>
                </div>
              </div>
              <div className="flex items-start gap-3">
                <ShieldCheck className="mt-0.5 h-5 w-5 shrink-0 text-emerald-600" />
                <div>
                  <h2 className="font-display text-sm font-bold text-slate-900">Dedicated Onboarding Support</h2>
                  <p className="mt-1 text-xs text-slate-600">Need help importing existing Excel student lists? Our team assists with bulk setup.</p>
                </div>
              </div>
            </div>

            <div className="rounded-2xl bg-slate-950 p-6 text-white shadow-sm">
              <p className="text-xs font-semibold uppercase tracking-wider text-cyan-400">Ready to Register?</p>
              <p className="mt-2 text-sm text-slate-300">Reserve your custom URL (`yourdomain.store/app/your-school`) right away.</p>
              <Link
                to="/register-institution"
                className="mt-4 inline-block rounded-xl bg-blue-600 px-4 py-2 text-xs font-semibold text-white hover:bg-blue-700"
              >
                Register Your Institution &rarr;
              </Link>
            </div>
          </div>

          {/* Right Form Column */}
          <div className="lg:col-span-7 rounded-2xl border border-slate-200 bg-white p-8 shadow-sm">
            <h2 className="font-display text-2xl font-bold text-slate-900">Send Us a Message</h2>
            <p className="mt-1 text-sm text-slate-500">We respond to all quote and demo inquiries promptly.</p>

            {submitted ? (
              <div className="mt-8 rounded-xl border border-emerald-200 bg-emerald-50 p-6 text-center">
                <CheckCircle2 className="mx-auto h-10 w-10 text-emerald-600" />
                <h3 className="mt-3 font-display text-lg font-bold text-emerald-900">Quote Request Received</h3>
                <p className="mt-1 text-sm text-emerald-700">We have received your inquiry and will reach out shortly.</p>
              </div>
            ) : (
              <form onSubmit={handleSubmit} className="mt-6 space-y-4">
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                  <div>
                    <label className="block text-xs font-semibold text-slate-700">Your Name *</label>
                    <input
                      required
                      value={form.name}
                      onChange={(e) => setForm({ ...form, name: e.target.value })}
                      className="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-600 focus:outline-none"
                      placeholder="Enter your full name"
                    />
                  </div>
                  <div>
                    <label className="block text-xs font-semibold text-slate-700">Email Address *</label>
                    <input
                      required
                      type="email"
                      value={form.email}
                      onChange={(e) => setForm({ ...form, email: e.target.value })}
                      className="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-600 focus:outline-none"
                      placeholder="name@example.com"
                    />
                  </div>
                </div>
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                  <div>
                    <label className="block text-xs font-semibold text-slate-700">Phone Number</label>
                    <input
                      value={form.phone}
                      onChange={(e) => setForm({ ...form, phone: e.target.value })}
                      className="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-600 focus:outline-none"
                      placeholder="03XX-XXXXXXX"
                    />
                  </div>
                  <div>
                    <label className="block text-xs font-semibold text-slate-700">Institution Name</label>
                    <input
                      value={form.institution_name}
                      onChange={(e) => setForm({ ...form, institution_name: e.target.value })}
                      className="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-600 focus:outline-none"
                      placeholder="Enter institution name"
                    />
                  </div>
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700">Subject *</label>
                  <input
                    required
                    value={form.subject}
                    onChange={(e) => setForm({ ...form, subject: e.target.value })}
                    className="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-600 focus:outline-none"
                    placeholder="Request for Quote / Product Demo"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700">Message *</label>
                  <textarea
                    required
                    rows={4}
                    value={form.message}
                    onChange={(e) => setForm({ ...form, message: e.target.value })}
                    className="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm focus:border-blue-600 focus:outline-none"
                    placeholder="Share your approximate student count, number of branches, and requirements..."
                  />
                </div>
                <button
                  type="submit"
                  disabled={loading}
                  className="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-blue-600 to-violet-600 px-6 py-3 text-sm font-semibold text-white shadow-sm transition hover:opacity-95 disabled:opacity-60"
                >
                  {loading ? <Loader2 className="h-4 w-4 animate-spin" /> : <Send className="h-4 w-4" />}
                  Submit Request
                </button>
              </form>
            )}
          </div>
        </div>
      </section>
    </PublicLayout>
  );
};
