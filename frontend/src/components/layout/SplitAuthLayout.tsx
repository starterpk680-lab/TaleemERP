import React from 'react';
import { Link } from 'react-router-dom';
import { ArrowLeft } from 'lucide-react';
import { BrandLogo } from '../ui/BrandLogo';
import { useBranding } from '../../context/BrandingContext';

interface SplitAuthLayoutProps {
  title: string;
  subtitle: string;
  children: React.ReactNode;
}

export const SplitAuthLayout: React.FC<SplitAuthLayoutProps> = ({ title, subtitle, children }) => {
  const { branding } = useBranding();

  return (
    <div className="min-h-screen bg-slate-100 flex items-center justify-center p-4 sm:p-6">
      <div className="grid w-full max-w-5xl overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-2xl lg:grid-cols-2">
        {/* Left Gradient Showcase (matches UI reference) */}
        <div className="hidden lg:flex flex-col justify-between bg-gradient-to-br from-blue-600 via-violet-600 to-cyan-500 p-10 text-white">
          <BrandLogo size="md" darkSurface />
          <div>
            <h2 className="font-display text-3xl font-bold leading-tight">
              Effortlessly manage your school or academy operations.
            </h2>
            <p className="mt-3 text-sm text-blue-100">
              Admissions, PKR fee ledgers, individual staff payroll, attendance, and bilingual A4 exam paper generation in one workspace.
            </p>
            <div className="mt-8 rounded-2xl border border-white/20 bg-white/10 p-5 backdrop-blur-md">
              <p className="text-xs font-semibold uppercase tracking-wider text-cyan-200">Centralized Workspace</p>
              <p className="mt-1 font-display text-lg font-bold">yourdomain.store/app/your-school</p>
            </div>
          </div>
          <p className="text-xs text-blue-100">&copy; {new Date().getFullYear()} {branding.platform_name}</p>
        </div>

        {/* Right Form Panel */}
        <div className="flex flex-col justify-between p-6 sm:p-10">
          <div className="flex items-center justify-between">
            <div className="lg:hidden">
              <BrandLogo size="sm" />
            </div>
            <Link
              to="/"
              className="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-500 transition hover:text-blue-600"
            >
              <ArrowLeft className="h-3.5 w-3.5" /> Back to website
            </Link>
          </div>

          <div className="my-auto py-8">
            <h1 className="font-display text-2xl font-bold text-slate-900">{title}</h1>
            <p className="mt-1.5 text-sm text-slate-500">{subtitle}</p>
            <div className="mt-6">{children}</div>
          </div>

          <p className="text-center text-xs text-slate-400">
            Protected by role-based access &amp; tenant isolation
          </p>
        </div>
      </div>
    </div>
  );
};
