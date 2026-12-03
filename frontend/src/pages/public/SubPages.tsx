import React, { useState } from 'react';
import { Link } from 'react-router-dom';
import {
  CheckCircle2,
  ArrowRight,
  Users,
  Wallet,
  Briefcase,
  BookOpen,
  FileSpreadsheet,
  ShieldCheck,
  Building2,
  GraduationCap,
  Layers,
  CalendarCheck,
  Clock,
  Sparkles,
  Award,
  Lock,
} from 'lucide-react';
import { PublicLayout } from '../../components/layout/PublicLayout';
import { usePublicCms } from '../../hooks/usePublicCms';
import { useBranding } from '../../context/BrandingContext';

const SubPageHero: React.FC<{
  badge: string;
  title: string;
  subtitle: string;
  ctaLabel?: string;
  ctaTo?: string;
}> = ({ badge, title, subtitle, ctaLabel = 'Start 7-Day Free Trial', ctaTo = '/register-institution' }) => (
  <section className="bg-gradient-to-br from-slate-950 via-blue-950 to-violet-950 py-14 text-white">
    <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
      <span className="inline-block rounded-full border border-cyan-400/30 bg-cyan-400/10 px-3.5 py-1 text-xs font-semibold text-cyan-300">
        {badge}
      </span>
      <h1 className="mt-4 max-w-3xl font-display text-3xl font-extrabold tracking-tight sm:text-4xl">
        {title}
      </h1>
      <p className="mt-3 max-w-2xl text-sm leading-relaxed text-slate-300 sm:text-base">{subtitle}</p>
      <div className="mt-6 flex flex-wrap gap-3">
        <Link
          to={ctaTo}
          className="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-blue-600 to-cyan-500 px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:opacity-95"
        >
          {ctaLabel} <ArrowRight className="h-4 w-4" />
        </Link>
        <Link
          to="/contact"
          className="inline-flex items-center gap-2 rounded-xl border border-white/20 bg-white/10 px-5 py-2.5 text-sm font-semibold text-white hover:bg-white/15"
        >
          Request for Quote
        </Link>
      </div>
    </div>
  </section>
);

export const FeaturesPage: React.FC = () => {
  const categories = [
    {
      title: 'Admissions & Student Management',
      icon: Users,
      items: [
        '7-Step animated student registration with draft autosave',
        'Configurable custom fields & required/optional field rules',
        'Sibling linking to shared parent accounts',
        'Bulk Excel/CSV import preview & duplicate detection',
        '13-Tab Student Profile, ID cards & branch transfers',
      ],
    },
    {
      title: 'PKR Fee Management & Ledger',
      icon: Wallet,
      items: [
        'Individual student fee agreements & custom fee heads',
        'Monthly, quarterly & annual challan generation',
        'Partial payments, scholarships, discounts & late fines',
        'Append-only immutable financial ledger & receipts',
        'Controlled refunds & branch-wise collection reports',
      ],
    },
    {
      title: 'Staff HR & Monthly Payroll',
      icon: Briefcase,
      items: [
        '7-Step employee onboarding & lifecycle statuses',
        'Individual salary structures & immutable revision history',
        'Monthly payroll snapshots (draft → approved → paid)',
        'Salary advances, employee loans & printable salary slips',
        '12-Tab Employee Profile & document vault',
      ],
    },
    {
      title: 'Examinations & Bilingual Paper Generator',
      icon: FileSpreadsheet,
      items: [
        'Question Bank (MCQs, Short/Long, Math, Images)',
        'English LTR, Urdu RTL (Nastaliq) & Bilingual EN+UR papers',
        'Duplicate-free auto-selection & manual reordering',
        'Answer key toggle & A4 PDF print export',
        'Marks entry, auto-grading, report cards & merit lists',
      ],
    },
    {
      title: 'Academics, Attendance & Timetable',
      icon: CalendarCheck,
      items: [
        'Dual School (Classes/Sections) & Academy (Courses/Batches)',
        'Daily student & staff attendance with leave approvals',
        'Weekly timetable with teacher conflict detection',
        'Homework assignments, submissions & study materials',
        'Library, Inventory, Transport & Printable Certificates',
      ],
    },
    {
      title: 'Multi-Branch, Portals & Security',
      icon: ShieldCheck,
      items: [
        'Isolated workspace at yourdomain.store/app/<slug>',
        'Multi-branch switcher & consolidated reporting',
        'Dedicated 14-Tab Parent Portal & 13-Tab Student Portal',
        '10 built-in roles + custom granular permissions',
        'Detailed audit logs & scheduled database backups',
      ],
    },
  ];

  return (
    <PublicLayout>
      <SubPageHero
        badge="Complete ERP Suite"
        title="Every Feature Built for Modern Schools & Academies"
        subtitle="Explore modular, zero-reload tools designed to eliminate paperwork, enforce financial accuracy, and connect administration, teachers, parents, and students."
      />
      <section className="py-16 bg-slate-50">
        <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 grid grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-3">
          {categories.map((cat) => {
            const Icon = cat.icon;
            return (
              <div
                key={cat.title}
                className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm transition hover:-translate-y-0.5 hover:border-blue-300 hover:shadow-md"
              >
                <div className="flex h-11 w-11 items-center justify-center rounded-xl bg-gradient-to-br from-blue-600 to-violet-600 text-white">
                  <Icon className="h-5 w-5" />
                </div>
                <h2 className="mt-4 font-display text-lg font-bold text-slate-900">{cat.title}</h2>
                <ul className="mt-4 space-y-2.5 text-sm text-slate-600">
                  {cat.items.map((item) => (
                    <li key={item} className="flex items-start gap-2">
                      <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0 text-emerald-500" />
                      <span>{item}</span>
                    </li>
                  ))}
                </ul>
              </div>
            );
          })}
        </div>
      </section>
    </PublicLayout>
  );
};

export const SolutionsPage: React.FC<{ focus?: 'schools' | 'academies' }> = ({ focus }) => {
  if (focus === 'schools') {
    return (
      <PublicLayout>
        <SubPageHero
          badge="For Schools"
          title="Purpose-Built ERP for K-12 & Local Schools"
          subtitle="Manage academic sessions, classes, sections, sibling fee concessions, transport routes, attendance, report cards, and leaving certificates effortlessly."
        />
        <section className="py-16 bg-slate-50">
          <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 grid grid-cols-1 gap-6 md:grid-cols-3">
            {[
              { icon: Building2, title: 'Classes, Sections & Sessions', desc: 'Organize Playgroup to Matric/O-Level with class teachers, roll numbers, and annual promotions.' },
              { icon: Users, title: 'Sibling Linking & Custom Fees', desc: 'Link brothers and sisters to one parent account while assigning individual tuition or transport fees.' },
              { icon: Award, title: 'Report Cards & Certificates', desc: 'Generate term DMCs, merit lists, character certificates, and school leaving certificates in one click.' },
              { icon: Wallet, title: 'PKR Monthly Challans', desc: 'Generate monthly vouchers with admission, exam, lab, and transport charges plus defaulter tracking.' },
              { icon: BookOpen, title: 'Library, Inventory & Transport', desc: 'Track book issues, stationery low-stock alerts, and vehicle/driver transport routes.' },
              { icon: ShieldCheck, title: '14-Tab Parent Portal', desc: 'Parents view linked children’s attendance, fee invoices, homework, timetable, and exam results.' },
            ].map((card) => {
              const Icon = card.icon;
              return (
                <div key={card.title} className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                  <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-blue-50 text-blue-600">
                    <Icon className="h-5 w-5" />
                  </div>
                  <h3 className="mt-4 font-display text-lg font-bold text-slate-900">{card.title}</h3>
                  <p className="mt-2 text-sm text-slate-600">{card.desc}</p>
                </div>
              );
            })}
          </div>
        </section>
      </PublicLayout>
    );
  }

  if (focus === 'academies') {
    return (
      <PublicLayout>
        <SubPageHero
          badge="For Academies & Coaching Centres"
          title="Built for Evening Academies, MDCAT/ECAT & Tuition Centres"
          subtitle="Never force your academy into a rigid school structure. Manage courses, morning/evening batches, teacher salaries, and bilingual exam papers."
        />
        <section className="py-16 bg-slate-50">
          <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 grid grid-cols-1 gap-6 md:grid-cols-3">
            {[
              { icon: Layers, title: 'Courses & Multi-Shift Batches', desc: 'Run FSC Pre-Medical, Pre-Engineering, MDCAT, ECAT, or 9th/10th batches across morning and evening shifts.' },
              { icon: Sparkles, title: 'Bilingual A4 Paper Generator', desc: 'Create weekly test series and grand tests in English, Urdu (Nastaliq RTL), or side-by-side Bilingual format.' },
              { icon: Briefcase, title: 'Flexible Teacher Payroll', desc: 'Configure fixed, hourly, or contract salaries, track advances/loans, and generate monthly salary slips.' },
              { icon: Wallet, title: 'Batch & Installment Fees', desc: 'Set course package fees, custom discounts, scholarships, and installment schedules per student.' },
              { icon: Clock, title: 'Conflict-Free Timetables', desc: 'Schedule batch instructors and rooms with automatic teacher conflict detection.' },
              { icon: GraduationCap, title: '13-Tab Student Portal', desc: 'Students access batch timetables, homework assignments, study materials, and test results.' },
            ].map((card) => {
              const Icon = card.icon;
              return (
                <div key={card.title} className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                  <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-violet-50 text-violet-600">
                    <Icon className="h-5 w-5" />
                  </div>
                  <h3 className="mt-4 font-display text-lg font-bold text-slate-900">{card.title}</h3>
                  <p className="mt-2 text-sm text-slate-600">{card.desc}</p>
                </div>
              );
            })}
          </div>
        </section>
      </PublicLayout>
    );
  }

  return (
    <PublicLayout>
      <SubPageHero
        badge="Solutions"
        title="One Intelligent ERP — Tailored for Every Educational Model"
        subtitle="Choose School Mode, Academy Mode, or run both together across multiple campuses."
      />
      <section className="py-16 bg-slate-50">
        <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 grid grid-cols-1 gap-6 md:grid-cols-2">
          {[
            {
              title: 'Schools (Playgroup to Matric / O-Level)',
              desc: 'Academic years, classes, sections, sibling fee linking, transport routes, report cards, and leaving certificates.',
              to: '/for-schools',
              cta: 'Explore School Solution',
            },
            {
              title: 'Private Academies & Coaching Centres',
              desc: 'Courses, morning/evening batches, entry-test series (MDCAT/ECAT), flexible teacher payroll, and bilingual paper generation.',
              to: '/for-academies',
              cta: 'Explore Academy Solution',
            },
            {
              title: 'Tuition Centres',
              desc: 'Fast student onboarding, subject-wise batch fees, daily attendance tracking, and monthly profit/loss clarity.',
              to: '/register-institution',
              cta: 'Start 7-Day Free Trial',
            },
            {
              title: 'Multi-Branch Educational Networks',
              desc: 'Manage multiple campuses under one institution with branch-level isolation and consolidated owner reporting.',
              to: '/contact',
              cta: 'Request Multi-Branch Quote',
            },
          ].map((sol) => (
            <div key={sol.title} className="flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-8 shadow-sm">
              <div>
                <h2 className="font-display text-2xl font-bold text-slate-900">{sol.title}</h2>
                <p className="mt-3 text-sm leading-relaxed text-slate-600">{sol.desc}</p>
              </div>
              <Link to={sol.to} className="mt-6 inline-flex items-center gap-1.5 text-sm font-semibold text-blue-600 hover:underline">
                {sol.cta} <ArrowRight className="h-4 w-4" />
              </Link>
            </div>
          ))}
        </div>
      </section>
    </PublicLayout>
  );
};

export const HowItWorksPage: React.FC = () => {
  const steps = [
    { num: '01', title: 'Submit Institution Application', desc: 'Register your school or academy and reserve your unique URL (yourdomain.store/app/your-school).' },
    { num: '02', title: 'Super Admin Approval & 7-Day Trial', desc: 'Once reviewed and approved by Super Admin, your isolated workspace and 7-day free trial activate immediately.' },
    { num: '03', title: 'Configure Branches & Academic Model', desc: 'Set up campuses and choose School (Classes/Sections), Academy (Courses/Batches), or Both.' },
    { num: '04', title: 'Onboard Staff & Individual Salaries', desc: 'Use the 7-step staff wizard to configure individual basic pay, allowances, deductions, and documents.' },
    { num: '05', title: 'Register Students & Custom Fees', desc: 'Enroll students with sibling linking, custom fields, and student-specific PKR fee agreements.' },
    { num: '06', title: 'Run Daily Operations Seamlessly', desc: 'Mark attendance, collect fees, run payroll, generate English/Urdu exam papers, and publish results.' },
    { num: '07', title: 'Simple Manual PKR Renewal', desc: 'Renew anytime via JazzCash, Easypaisa, or Bank Transfer. Includes a 3-day grace period and safe read-only data preservation.' },
  ];

  return (
    <PublicLayout>
      <SubPageHero
        badge="Onboarding Journey"
        title="How It Works — From Application to Daily Operations"
        subtitle="Launch your institution’s complete digital workspace in 7 clear steps."
      />
      <section className="py-16 bg-slate-50">
        <div className="mx-auto max-w-4xl px-4 sm:px-6 lg:px-8 space-y-4">
          {steps.map((s) => (
            <div key={s.num} className="flex items-start gap-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
              <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-blue-600 to-violet-600 font-display text-sm font-bold text-white">
                {s.num}
              </span>
              <div>
                <h2 className="font-display text-lg font-bold text-slate-900">{s.title}</h2>
                <p className="mt-1 text-sm text-slate-600">{s.desc}</p>
              </div>
            </div>
          ))}
        </div>
      </section>
    </PublicLayout>
  );
};

export const PricingPage: React.FC = () => {
  const { data: cms } = usePublicCms();
  const [selectedPlan, setSelectedPlan] = useState<string>('professional');

  return (
    <PublicLayout>
      <SubPageHero
        badge="Tailored PKR Plans"
        title="Flexible Plans for Every School & Academy"
        subtitle="Click a plan below to select it and request a custom PKR quote. Every approved institution starts with a 7-day free trial."
      />
      <section className="py-16 bg-slate-50">
        <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
          <div className="grid grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-4">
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
                      ? 'border-blue-600 bg-white ring-2 ring-blue-600/20 shadow-lg -translate-y-1'
                      : 'border-slate-200 bg-white shadow-sm hover:border-blue-300'
                  }`}
                >
                  {isSelected && (
                    <span className="absolute -top-3 right-4 rounded-full bg-gradient-to-r from-blue-600 to-violet-600 px-3 py-0.5 text-[11px] font-bold text-white">
                      Selected
                    </span>
                  )}
                  <div>
                    <h2 className="font-display text-xl font-bold text-slate-900">{plan.name}</h2>
                    <p className="mt-2 text-sm text-slate-600">{plan.description}</p>
                    <div className={`mt-4 rounded-xl p-3 text-center ${isSelected ? 'bg-blue-600 text-white' : 'bg-blue-50 text-blue-700'}`}>
                      <p className="font-display text-base font-bold">Contact for Quote</p>
                      <p className={`text-xs ${isSelected ? 'text-blue-100' : 'text-blue-600'}`}>
                        Up to {plan.max_students} students • {plan.max_branches} branch(es)
                      </p>
                    </div>
                    <ul className="mt-4 space-y-2 text-sm text-slate-700">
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
                    className={`mt-6 inline-flex w-full items-center justify-center gap-1.5 rounded-xl px-4 py-2.5 text-sm font-semibold text-white ${
                      isSelected ? 'bg-gradient-to-r from-blue-600 to-violet-600' : 'bg-slate-900 hover:bg-blue-600'
                    }`}
                  >
                    Request for Quote <ArrowRight className="h-4 w-4" />
                  </Link>
                </div>
              );
            })}
          </div>
        </div>
      </section>
    </PublicLayout>
  );
};

export const AboutPage: React.FC = () => {
  const { branding } = useBranding();
  return (
    <PublicLayout>
      <SubPageHero
        badge="About Us"
        title={`Built for Local Educational Excellence — ${branding.platform_name}`}
        subtitle="We believe every local school, private academy, and coaching centre deserves reliable, secure, enterprise-grade software without complexity."
      />
      <section className="py-16 bg-slate-50">
        <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 grid grid-cols-1 gap-6 md:grid-cols-3">
          {[
            { icon: Lock, title: 'Strict Tenant Isolation', desc: 'Every institution operates in its own isolated workspace with server-enforced access control and audit trails.' },
            { icon: Wallet, title: 'Financial Integrity First', desc: 'Immutable PKR fee ledgers, individual student agreements, and locked monthly payroll snapshots prevent silent errors.' },
            { icon: Sparkles, title: 'Zero-Reload Modern UX', desc: 'Built as a responsive single-page application so staff can mark attendance, collect fees, and print papers without delays.' },
          ].map((pillar) => {
            const Icon = pillar.icon;
            return (
              <div key={pillar.title} className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-blue-50 text-blue-600">
                  <Icon className="h-5 w-5" />
                </div>
                <h2 className="mt-4 font-display text-lg font-bold text-slate-900">{pillar.title}</h2>
                <p className="mt-2 text-sm leading-relaxed text-slate-600">{pillar.desc}</p>
              </div>
            );
          })}
        </div>
      </section>
    </PublicLayout>
  );
};

export const LegalPage: React.FC<{ title: string }> = ({ title }) => (
  <PublicLayout>
    <div className="mx-auto max-w-4xl px-4 py-16 sm:px-6 lg:px-8">
      <h1 className="font-display text-3xl font-bold text-slate-900">{title}</h1>
      <p className="mt-4 text-sm leading-relaxed text-slate-600">
        This policy is configurable from the Super Admin Website Management panel and governs tenant data isolation, subscription renewals, 3-day grace periods, and read-only data preservation.
      </p>
    </div>
  </PublicLayout>
);
