import React, { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { motion } from 'framer-motion';
import {
  ArrowRight,
  CheckCircle2,
  ChevronDown,
  Users,
  Wallet,
  FileText,
  CalendarCheck,
  BookOpen,
  GraduationCap,
  Building2,
  Sparkles,
  BarChart3,
  Clock,
  Layers,
} from 'lucide-react';
import { PublicLayout } from '../../components/layout/PublicLayout';
import { usePublicCms } from '../../hooks/usePublicCms';
import { DEFAULT_FAQS } from '../../data/defaultCms';

const AnimatedNumber: React.FC<{
  target: number;
  decimals?: number;
  prefix?: string;
  suffix?: string;
}> = ({ target, decimals = 0, prefix = '', suffix = '' }) => {
  const [val, setVal] = useState(0);

  useEffect(() => {
    let frame: number;
    const duration = 1100;
    const start = performance.now();

    const tick = (now: number) => {
      const progress = Math.min(1, (now - start) / duration);
      const eased = 1 - Math.pow(1 - progress, 3);
      setVal(target * eased);
      if (progress < 1) {
        frame = requestAnimationFrame(tick);
      }
    };

    frame = requestAnimationFrame(tick);
    return () => cancelAnimationFrame(frame);
  }, [target]);

  const formatted =
    decimals > 0
      ? val.toFixed(decimals)
      : Math.round(val).toLocaleString();

  return (
    <span>
      {prefix}
      {formatted}
      {suffix}
    </span>
  );
};

const FEATURE_CARDS = [
  { title: 'Student Management', desc: '7-step registration, sibling linking, B-Form, ID cards & 13-tab profiles.', icon: Users },
  { title: 'Admissions Workflow', desc: 'Pending, approved, enrolled, transferred & withdrawn status tracking.', icon: GraduationCap },
  { title: 'Staff & HR Management', desc: 'Multi-step onboarding, lifecycle statuses, qualifications & documents.', icon: Building2 },
  { title: 'Salary & Payroll', desc: 'Individual salary structures, allowances, advances, loans & payroll slips.', icon: Wallet },
  { title: 'Fee Management', desc: 'Student-specific fee agreements, PKR challans, installments & immutable ledger.', icon: BarChart3 },
  { title: 'Attendance Tracking', desc: 'Branch-wise student & staff attendance, leaves & monthly summaries.', icon: CalendarCheck },
  { title: 'Examination Management', desc: 'Exam schedules, marks entry, approvals & merit lists.', icon: FileText },
  { title: 'Question Bank', desc: 'MCQs, short/long, math, images & bilingual English/Urdu support.', icon: BookOpen },
  { title: 'Automatic Paper Generator', desc: 'Drag-and-drop & auto A4 PDF papers with English LTR + Urdu RTL.', icon: Sparkles },
  { title: 'Results & Report Cards', desc: 'Auto percentages, grades, positions & printable report cards.', icon: CheckCircle2 },
  { title: 'Timetable & Homework', desc: 'Conflict-aware timetables, assignments & student submissions.', icon: Clock },
  { title: 'Parent & Student Portals', desc: 'Dedicated self-service portals scoped to linked children & own data.', icon: Layers },
];

const PREVIEW_TABS = [
  { id: 'admin', label: 'Admin Dashboard', metric: '1,240 Active Students', sub: '94.2% Today Attendance • Rs. 1.85M Collected (Demo)' },
  { id: 'students', label: 'Student Management', metric: '7-Step Admission Wizard', sub: 'Custom fields, sibling linking & instant ID cards (Demo)' },
  { id: 'fees', label: 'Fee Management', metric: 'PKR Immutable Ledger', sub: 'Individual student fee agreements & partial payments (Demo)' },
  { id: 'staff', label: 'Staff & Payroll', metric: 'Individual Salary Rules', sub: 'Fixed, hourly, percentage & advance deductions (Demo)' },
  { id: 'exams', label: 'Examinations', metric: 'Automated Merit Lists', sub: 'Marks approval, grading & printable DMCs (Demo)' },
  { id: 'paper', label: 'Paper Generator', metric: 'English + Urdu A4 PDF', sub: 'Bilingual Question Bank & instant answer keys (Demo)' },
];

export const HomePage: React.FC = () => {
  const { data: cms } = usePublicCms();
  const [activePreview, setActivePreview] = useState('admin');
  const [openFaq, setOpenFaq] = useState<number | null>(0);
  const [selectedPlan, setSelectedPlan] = useState<string>('professional');

  const currentPreview = PREVIEW_TABS.find((t) => t.id === activePreview) ?? PREVIEW_TABS[0];

  return (
    <PublicLayout>
      {/* 1. Hero Section */}
      <section className="relative overflow-hidden bg-blue-950 text-white">
        <img
          src="/images/hero-campus.jpg"
          alt="Modern School and Academy Campus"
          className="pointer-events-none absolute inset-0 h-full w-full object-cover object-center opacity-80"
        />
        <div className="pointer-events-none absolute inset-0 bg-gradient-to-r from-slate-950/85 via-blue-900/60 to-blue-950/45" />
        <div className="relative z-10 mx-auto max-w-7xl px-4 pt-10 pb-16 sm:px-6 lg:px-8 lg:pt-12 lg:pb-20">
          <div className="grid grid-cols-1 items-center gap-10 lg:grid-cols-2">
            <motion.div
              initial={{ opacity: 0, y: 18 }}
              animate={{ opacity: 1, y: 0 }}
              transition={{ duration: 0.4 }}
            >
              <h1 className="font-display text-4xl font-extrabold tracking-tight sm:text-5xl">
                Manage Your Entire School or Academy From One Powerful Platform.
              </h1>
              <p className="mt-5 text-base leading-relaxed text-slate-200 sm:text-lg">
                From student admissions and staff management to fees, salaries, examinations, and automated paper generation, manage your entire educational institution in one intelligent ERP.
              </p>
              <div className="mt-8 flex flex-wrap items-center gap-4">
                <Link
                  to="/register-institution"
                  className="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-blue-600 to-cyan-500 px-6 py-3.5 text-sm font-semibold text-white shadow-lg shadow-blue-600/25 transition hover:opacity-95"
                >
                  Start 7-Day Free Trial
                  <ArrowRight className="h-4 w-4" />
                </Link>
                <Link
                  to="/features"
                  className="inline-flex items-center gap-2 rounded-xl border border-white/25 bg-white/10 px-6 py-3.5 text-sm font-semibold text-white backdrop-blur-sm transition hover:bg-white/15"
                >
                  Explore Features
                </Link>
              </div>
              <p className="mt-4 text-xs text-slate-300">
                Isolated workspace at <span className="text-cyan-300">yourdomain.store/app/your-school</span> • Multi-branch ready
              </p>
            </motion.div>

            {/* Hero Dashboard Preview Card */}
            <motion.div
              initial={{ opacity: 0, scale: 0.96 }}
              animate={{ opacity: 1, scale: 1 }}
              transition={{ duration: 0.45, delay: 0.1 }}
              className="rounded-2xl border border-white/20 bg-slate-950/65 p-6 backdrop-blur-md shadow-2xl"
            >
              <div className="flex items-center justify-between border-b border-white/10 pb-3">
                <span className="text-xs font-semibold uppercase tracking-wider text-cyan-300">
                  Live Platform Overview
                </span>
                <span className="rounded-full bg-emerald-500/20 px-2.5 py-0.5 text-xs font-medium text-emerald-300">
                  Live SPA Sync
                </span>
              </div>
              <div className="mt-5 grid grid-cols-2 gap-4">
                <div className="rounded-xl bg-slate-900/80 p-4 border border-white/10">
                  <p className="text-xs text-slate-400">Active Students</p>
                  <p className="mt-1 font-display text-2xl font-bold">
                    <AnimatedNumber target={1240} />
                  </p>
                </div>
                <div className="rounded-xl bg-slate-900/80 p-4 border border-white/10">
                  <p className="text-xs text-slate-400">Monthly Fee Collection</p>
                  <p className="mt-1 font-display text-2xl font-bold text-cyan-300">
                    <AnimatedNumber target={1.85} decimals={2} prefix="PKR " suffix="M" />
                  </p>
                </div>
                <div className="rounded-xl bg-slate-900/80 p-4 border border-white/10">
                  <p className="text-xs text-slate-400">Today Attendance</p>
                  <p className="mt-1 font-display text-2xl font-bold text-emerald-300">
                    <AnimatedNumber target={94.2} decimals={1} suffix="%" />
                  </p>
                </div>
                <div className="rounded-xl bg-slate-900/80 p-4 border border-white/10">
                  <p className="text-xs text-slate-400">Generated Papers</p>
                  <motion.p
                    initial={{ opacity: 0, y: 6 }}
                    animate={{ opacity: 1, y: 0 }}
                    transition={{ duration: 0.6, delay: 0.35 }}
                    className="mt-1 font-display text-2xl font-bold text-violet-300"
                  >
                    EN + UR
                  </motion.p>
                </div>
              </div>
            </motion.div>
          </div>
        </div>
      </section>

      {/* 2. Trust & Statistics Section (Clearly labeled illustrative demo) */}
      <section className="border-b border-slate-200 bg-white py-10">
        <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
          <p className="mb-6 text-center text-xs font-semibold uppercase tracking-wider text-slate-400">
            Platform Capacity &amp; Illustrative Demo Benchmarks
          </p>
          <div className="grid grid-cols-2 gap-6 md:grid-cols-4 text-center">
            {[
              { label: 'Multi-Branch Workspaces', value: 'Isolated' },
              { label: 'Student & Fee Records', value: 'PKR Ledger' },
              { label: 'Role-Based Portals', value: '10 Roles' },
              { label: 'Exam & Paper Engine', value: 'EN + Urdu' },
            ].map((stat) => (
              <div key={stat.label} className="rounded-xl bg-slate-50 p-4 border border-slate-100">
                <p className="font-display text-2xl font-bold text-blue-600">{stat.value}</p>
                <p className="mt-1 text-xs font-medium text-slate-600">{stat.label}</p>
              </div>
            ))}
          </div>
        </div>
      </section>

      {/* 3. Problem & Solution Section */}
      <section className="py-16 bg-gradient-to-b from-slate-50 to-white">
        <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
          <div className="text-center max-w-2xl mx-auto">
            <span className="inline-block rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-blue-700">
              Problems Solved
            </span>
            <h2 className="mt-3 font-display text-3xl font-bold text-slate-900">
              Built to Eliminate Daily Administrative Chaos
            </h2>
            <p className="mt-3 text-slate-600">
              Replace scattered paper registers and error-prone spreadsheets with one unified ERP.
            </p>
          </div>
          <div className="mt-10 grid grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-3">
            {[
              ['Paper-Based Student Records', '7-step digital registration with custom fields, documents & instant ID cards.', Users],
              ['Manual Fee Calculations', 'Automated PKR challans, individual student fee agreements & defaulter tracking.', Wallet],
              ['Complex Salary & Payroll', 'Individual salary structures, advances, loans & immutable monthly payroll slips.', BarChart3],
              ['Attendance Tracking Gaps', 'Branch-wise daily student & staff attendance with monthly reports.', CalendarCheck],
              ['Exam & Paper Preparation', 'Question Bank + automatic A4 PDF Paper Generator (English & Urdu).', FileText],
              ['Scattered Branch Reporting', 'Consolidated & branch-wise dashboards with live zero-reload updates.', Building2],
            ].map(([problem, solution, IconComponent], index) => {
              const Icon = IconComponent as React.ElementType;
              return (
                <div
                  key={problem as string}
                  className="group flex flex-col justify-between rounded-2xl border border-slate-200/80 bg-white p-6 shadow-[0_4px_20px_-4px_rgba(15,23,42,0.06)] transition-all duration-200 hover:-translate-y-1 hover:border-blue-300 hover:shadow-[0_12px_30px_-6px_rgba(37,99,235,0.14)]"
                >
                  <div>
                    <div className="flex items-center justify-between">
                      <div className="flex h-11 w-11 items-center justify-center rounded-xl bg-gradient-to-br from-blue-600 to-violet-600 text-white shadow-sm transition-transform duration-200 group-hover:scale-105">
                        <Icon className="h-5 w-5" />
                      </div>
                      <span className="font-display text-xs font-bold tracking-wider text-slate-300">
                        0{index + 1}
                      </span>
                    </div>
                    <h3 className="mt-5 font-display text-lg font-bold text-slate-900">
                      {problem as string}
                    </h3>
                  </div>

                  <div className="mt-4 border-t border-slate-100 pt-4 flex items-start gap-2.5">
                    <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0 text-emerald-500" />
                    <p className="text-sm leading-relaxed text-slate-600">
                      {solution as string}
                    </p>
                  </div>
                </div>
              );
            })}
          </div>
        </div>
      </section>

      {/* 4. Features Overview */}
      <section className="py-16 bg-white">
        <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
          <div className="text-center max-w-2xl mx-auto">
            <h2 className="font-display text-3xl font-bold text-slate-900">Everything Your Institution Needs</h2>
            <p className="mt-3 text-slate-600">Modular, permission-controlled tools built for speed and accuracy.</p>
          </div>
          <div className="mt-10 grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">
            {FEATURE_CARDS.map((feat) => {
              const Icon = feat.icon;
              return (
                <div
                  key={feat.title}
                  className="rounded-2xl border border-slate-200 bg-slate-50/50 p-6 transition hover:-translate-y-0.5 hover:border-blue-200 hover:bg-white hover:shadow-md"
                >
                  <div className="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-blue-600/10 text-blue-600">
                    <Icon className="h-5 w-5" />
                  </div>
                  <h3 className="mt-4 font-display text-lg font-semibold text-slate-900">{feat.title}</h3>
                  <p className="mt-1.5 text-sm text-slate-600">{feat.desc}</p>
                </div>
              );
            })}
          </div>
        </div>
      </section>

      {/* 5. Separate Solutions */}
      <section className="py-16 bg-slate-50">
        <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
          <h2 className="text-center font-display text-3xl font-bold text-slate-900">
            Tailored for Every Type of Educational Institution
          </h2>
          <div className="mt-10 grid grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-4">
            {[
              { title: 'Schools', desc: 'Academic sessions, classes, sections, annual exams, report cards & transport.' },
              { title: 'Private Academies', desc: 'Courses, morning/evening batches, test series & bilingual paper generation.' },
              { title: 'Coaching Centres', desc: 'Entry-test batches (MDCAT/ECAT), subject-wise teachers & installment fees.' },
              { title: 'Tuition Centres', desc: 'Simple monthly fee tracking, daily attendance & quick student onboarding.' },
            ].map((sol) => (
              <div key={sol.title} className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <h3 className="font-display text-lg font-bold text-slate-900">{sol.title}</h3>
                <p className="mt-2 text-sm text-slate-600">{sol.desc}</p>
              </div>
            ))}
          </div>
        </div>
      </section>

      {/* 6. Interactive Dashboard Preview (Demo Content) */}
      <section className="py-16 bg-white">
        <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
          <div className="text-center max-w-2xl mx-auto">
            <span className="rounded-full bg-violet-100 px-3 py-1 text-xs font-semibold text-violet-700">
              Interactive Demo Preview
            </span>
            <h2 className="mt-3 font-display text-3xl font-bold text-slate-900">Explore the Workspace</h2>
          </div>
          <div className="mt-8 flex flex-wrap justify-center gap-2">
            {PREVIEW_TABS.map((tab) => (
              <button
                key={tab.id}
                type="button"
                onClick={() => setActivePreview(tab.id)}
                className={`rounded-xl px-4 py-2 text-sm font-semibold transition ${
                  activePreview === tab.id
                    ? 'bg-blue-600 text-white shadow-sm'
                    : 'bg-slate-100 text-slate-700 hover:bg-slate-200'
                }`}
              >
                {tab.label}
              </button>
            ))}
          </div>
          <div className="mt-6 mx-auto max-w-3xl rounded-2xl border border-slate-200 bg-slate-950 p-8 text-white shadow-xl">
            <p className="text-xs font-semibold uppercase tracking-wider text-cyan-400">
              Demo Workspace Module — {currentPreview.label}
            </p>
            <h3 className="mt-2 font-display text-2xl font-bold">{currentPreview.metric}</h3>
            <p className="mt-2 text-sm text-slate-300">{currentPreview.sub}</p>
          </div>
        </div>
      </section>

      {/* 7. Benefits & 8. How It Works */}
      <section className="py-16 bg-slate-50">
        <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 grid grid-cols-1 gap-12 lg:grid-cols-2">
          <div>
            <h2 className="font-display text-2xl font-bold text-slate-900">Why Institutions Choose Us</h2>
            <ul className="mt-6 grid grid-cols-1 gap-3 sm:grid-cols-2 text-sm text-slate-700">
              {[
                'Save administrative hours daily',
                'Eliminate paper registers',
                '100% accurate PKR fee ledger',
                'Track every student & branch',
                'Automate staff payroll',
                'Parent & Student self-service',
                'Generate A4 English/Urdu papers',
                'Access securely anywhere',
              ].map((b) => (
                <li key={b} className="flex items-center gap-2 rounded-xl bg-white p-3 border border-slate-200">
                  <CheckCircle2 className="h-4 w-4 shrink-0 text-emerald-500" />
                  <span>{b}</span>
                </li>
              ))}
            </ul>
          </div>
          <div>
            <h2 className="font-display text-2xl font-bold text-slate-900">How It Works (7 Simple Steps)</h2>
            <ol className="mt-6 space-y-2.5 text-sm text-slate-700">
              {[
                'Submit your institution registration application',
                'Get Super Admin approval & 7-day free trial activation',
                'Configure branches, sessions, classes or batches',
                'Add staff & configure individual salary structures',
                'Register students with custom fee agreements',
                'Track attendance, fees, payroll & examinations',
                'Renew seamlessly via JazzCash, Easypaisa or Bank Transfer',
              ].map((step, idx) => (
                <li key={step} className="flex items-center gap-3 rounded-xl bg-white p-3 border border-slate-200">
                  <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-blue-600 text-xs font-bold text-white">
                    {idx + 1}
                  </span>
                  <span>{step}</span>
                </li>
              ))}
            </ol>
          </div>
        </div>
      </section>

      {/* 9. Pricing Section (Selectable Plans — Contact for Quote, NO public prices) */}
      <section className="py-16 bg-white" id="pricing">
        <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
          <div className="text-center max-w-2xl mx-auto">
            <h2 className="font-display text-3xl font-bold text-slate-900">Flexible Plans for Every Institution Size</h2>
            <p className="mt-3 text-slate-600">
              Click any plan to select it. Every plan includes a 7-day free trial after approval.
            </p>
          </div>
          <div className="mt-10 grid grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-4">
            {(cms?.plans ?? []).map((plan) => {
              const isSelected = selectedPlan === plan.slug;
              return (
                <div
                  key={plan.slug}
                  role="button"
                  tabIndex={0}
                  onClick={() => setSelectedPlan(plan.slug)}
                  onKeyDown={(e) => {
                    if (e.key === 'Enter' || e.key === ' ') setSelectedPlan(plan.slug);
                  }}
                  className={`relative flex cursor-pointer flex-col justify-between rounded-2xl border p-6 transition-all duration-200 ${
                    isSelected
                      ? 'border-blue-600 bg-blue-50/40 ring-2 ring-blue-600/20 shadow-lg -translate-y-1'
                      : 'border-slate-200 bg-slate-50/50 shadow-sm hover:border-blue-300 hover:bg-white'
                  }`}
                >
                  {isSelected && (
                    <span className="absolute -top-3 right-4 rounded-full bg-gradient-to-r from-blue-600 to-violet-600 px-3 py-0.5 text-[11px] font-bold text-white shadow-sm">
                      Selected Plan
                    </span>
                  )}
                  <div>
                    <h3 className="font-display text-xl font-bold text-slate-900">{plan.name}</h3>
                    <p className="mt-2 text-sm text-slate-600">{plan.description}</p>
                    <div
                      className={`mt-5 rounded-xl px-4 py-3 text-center transition ${
                        isSelected ? 'bg-blue-600 text-white' : 'bg-blue-50 text-blue-700'
                      }`}
                    >
                      <p className="font-display text-base font-bold">Contact for Quote</p>
                      <p className={`text-xs ${isSelected ? 'text-blue-100' : 'text-blue-600'}`}>
                        Up to {plan.max_students} students • {plan.max_branches} branch(es)
                      </p>
                    </div>
                    <ul className="mt-5 space-y-2 text-sm text-slate-700">
                      {(plan.features_json ?? []).map((f) => (
                        <li key={f} className="flex items-start gap-2">
                          <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0 text-emerald-500" />
                          <span>{f}</span>
                        </li>
                      ))}
                    </ul>
                  </div>
                  <Link
                    to={`/contact?plan=${plan.slug}`}
                    onClick={(e) => e.stopPropagation()}
                    className={`mt-6 block w-full rounded-xl px-4 py-2.5 text-center text-sm font-semibold transition ${
                      isSelected
                        ? 'bg-gradient-to-r from-blue-600 to-violet-600 text-white shadow-sm hover:opacity-95'
                        : 'bg-slate-900 text-white hover:bg-blue-600'
                    }`}
                  >
                    {isSelected ? `Request Quote (${plan.name})` : 'Request for Quote'}
                  </Link>
                </div>
              );
            })}
          </div>
        </div>
      </section>

      {/* 10. Testimonials (Clearly labeled placeholders) */}
      <section className="py-16 bg-slate-50">
        <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
          <h2 className="text-center font-display text-3xl font-bold text-slate-900">What Institutions Say</h2>
          <p className="mt-2 text-center text-xs text-slate-500">
            Illustrative placeholder examples (managed via Super Admin Testimonials)
          </p>
          <div className="mt-8 grid grid-cols-1 gap-6 md:grid-cols-3">
            {(cms?.testimonials ?? []).map((item) => (
              <div key={item.id} className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <p className="text-sm italic text-slate-700">“{item.quote}”</p>
                <div className="mt-4 border-t border-slate-100 pt-3">
                  <p className="text-sm font-semibold text-slate-900">{item.author_name}</p>
                  <p className="text-xs text-slate-500">
                    {item.role} — {item.institution_name}
                  </p>
                </div>
              </div>
            ))}
          </div>
        </div>
      </section>

      {/* 11. FAQ Section */}
      <section className="py-16 bg-white">
        <div className="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
          <h2 className="text-center font-display text-3xl font-bold text-slate-900">Frequently Asked Questions</h2>
          <div className="mt-8 space-y-3">
            {DEFAULT_FAQS.map((faq, idx) => (
              <div key={faq.q} className="rounded-xl border border-slate-200 bg-slate-50/50">
                <button
                  type="button"
                  onClick={() => setOpenFaq(openFaq === idx ? null : idx)}
                  className="flex w-full items-center justify-between px-5 py-4 text-left text-sm font-semibold text-slate-900"
                >
                  <span>{faq.q}</span>
                  <ChevronDown
                    className={`h-4 w-4 shrink-0 text-slate-500 transition-transform duration-200 ${
                      openFaq === idx ? 'rotate-180' : ''
                    }`}
                  />
                </button>
                {openFaq === idx && (
                  <div className="px-5 pb-4 text-sm text-slate-600">{faq.a}</div>
                )}
              </div>
            ))}
          </div>
        </div>
      </section>
    </PublicLayout>
  );
};
