import React, { createContext, useContext, useState } from 'react';
import { Navigate, NavLink, Outlet, useLocation, useNavigate, useParams } from 'react-router-dom';
import {
  LayoutDashboard,
  Building2,
  BookOpen,
  SlidersHorizontal,
  UserPlus,
  Users,
  Bell,
  Menu,
  X,
  AlertTriangle,
  Lock,
  GitBranch,
  Briefcase,
  UserCheck,
  CalendarCheck,
  Wallet,
  Banknote,
  FileSpreadsheet,
  CalendarDays,
  HeartHandshake,
  GraduationCap,
  Boxes,
  FileBarChart2,
  Settings,
  CreditCard,
  Database,
  PanelLeftClose,
  LogOut,
} from 'lucide-react';
import { BrandLogo } from '../../components/ui/BrandLogo';
import { BranchItem, INITIAL_BRANCHES } from './institutionMockData';
import { apiClient } from '../../api/client';
import { useToast } from '../../context/ToastContext';
import { useLiveModuleState } from '../../hooks/useLiveModuleState';

interface TenantWorkspaceContextValue {
  slug: string;
  branches: BranchItem[];
  setBranches: React.Dispatch<React.SetStateAction<BranchItem[]>>;
  activeBranchId: number | 'all';
  setActiveBranchId: (id: number | 'all') => void;
  subscriptionStatus: 'trial' | 'active' | 'grace_period' | 'read_only';
  daysRemaining: number;
  academicModel: 'school' | 'academy' | 'both';
  setAcademicModel: (m: 'school' | 'academy' | 'both') => void;
}

const TenantWorkspaceContext = createContext<TenantWorkspaceContextValue | null>(null);

export const useTenantWorkspace = () => {
  const ctx = useContext(TenantWorkspaceContext);
  if (!ctx) throw new Error('useTenantWorkspace must be used inside InstitutionLayout');
  return ctx;
};

export const InstitutionLayout: React.FC = () => {
  const { slug = 'demo-school' } = useParams();
  const navigate = useNavigate();
  const location = useLocation();
  const { showToast } = useToast();
  const [pinnedCollapsed, setPinnedCollapsed] = useState(false);
  const [hovered, setHovered] = useState(false);
  const [mobileOpen, setMobileOpen] = useState(false);
  const [branches, setBranches] = useLiveModuleState<BranchItem[]>(`tenant:${slug}`, 'branches', INITIAL_BRANCHES);
  const [activeBranchId, setActiveBranchId] = useState<number | 'all'>('all');
  const [academicModel, setAcademicModel] = useLiveModuleState<'school' | 'academy' | 'both'>(`tenant:${slug}`, 'academic_model', 'both');

  const isVisuallyCollapsed = pinnedCollapsed && !hovered;
  const [renewOpen, setRenewOpen] = useState(false);
  const [renewMethod, setRenewMethod] = useState('jazzcash');
  const [renewRef, setRenewRef] = useState('');
  const [renewReceipt, setRenewReceipt] = useState<File | null>(null);

  const handleSignOut = async () => {
    await apiClient.post('/auth/logout').catch(() => {});
    localStorage.removeItem('erp_auth_token');
    localStorage.removeItem('erp_dashboard_path');
    localStorage.removeItem('erp_user_role');
    showToast('info', 'Signed Out', 'You have been signed out.');
    navigate('/login');
  };

  // Read live subscription state (including Super Admin trial expiry -> read_only)
  const [subscriptionStatus] = useState<'trial' | 'active' | 'grace_period' | 'read_only'>(() => {
    try {
      const saved: any[] = JSON.parse(localStorage.getItem('erp_institutions_state') || '[]');
      const match = saved.find((i) => i.slug === slug);
      if (match?.subscription_status) return match.subscription_status;
    } catch {
      // ignore
    }
    return 'trial';
  });
  const daysRemaining = subscriptionStatus === 'read_only' ? 0 : 7;

  if (!localStorage.getItem('erp_auth_token')) {
    return <Navigate to="/login" replace />;
  }

  const isSubscriptionRoute = location.pathname.endsWith('/subscription');

  const navItems = [
    { to: `/app/${slug}`, label: 'Dashboard', icon: LayoutDashboard, end: true },
    { to: `/app/${slug}/branches`, label: 'Branches & Campuses', icon: GitBranch },
    { to: `/app/${slug}/academics`, label: 'Academics (School/Academy)', icon: BookOpen },
    { to: `/app/${slug}/custom-fields`, label: 'Custom Fields Builder', icon: SlidersHorizontal },
    { to: `/app/${slug}/students/register`, label: '7-Step Registration', icon: UserPlus },
    { to: `/app/${slug}/students`, label: 'Students Directory', icon: Users, end: true },
    { to: `/app/${slug}/staff/register`, label: '7-Step Staff Onboarding', icon: UserCheck },
    { to: `/app/${slug}/staff`, label: 'Staff Directory', icon: Briefcase, end: true },
    { to: `/app/${slug}/attendance`, label: 'Attendance & Leaves', icon: CalendarCheck },
    { to: `/app/${slug}/fees`, label: 'Fee Management', icon: Wallet },
    { to: `/app/${slug}/payroll`, label: 'Salary & Payroll', icon: Banknote },
    { to: `/app/${slug}/exams`, label: 'Exams & Paper Generator', icon: FileSpreadsheet },
    { to: `/app/${slug}/timetable-homework`, label: 'Timetable & Homework', icon: CalendarDays },
    { to: `/app/${slug}/parent`, label: 'Parent Portal (14 Tabs)', icon: HeartHandshake },
    { to: `/app/${slug}/student`, label: 'Student Portal (13 Tabs)', icon: GraduationCap },
    { to: `/app/${slug}/operations`, label: 'Operations (Lib/Inv/Trans)', icon: Boxes },
    { to: `/app/${slug}/reports`, label: 'Reports & Exports', icon: FileBarChart2 },
    { to: `/app/${slug}/subscription`, label: 'Subscription & Billing', icon: CreditCard },
    { to: `/app/${slug}/backups`, label: 'Data & Backups', icon: Database },
    { to: `/app/${slug}/settings`, label: 'Settings', icon: Settings },
  ];

  const activeBranchName =
    activeBranchId === 'all'
      ? 'All Branches (Consolidated)'
      : branches.find((b) => b.id === activeBranchId)?.name ?? 'Main Campus';

  const renderSidebar = (isMobile = false) => {
    const collapsed = isMobile ? false : isVisuallyCollapsed;

    return (
      <div
        onMouseLeave={() => {
          if (!isMobile && pinnedCollapsed) setHovered(false);
        }}
        className="flex h-full flex-col bg-slate-950 text-slate-300"
      >
        <div className="flex items-center justify-between border-b border-slate-800 px-4 py-4">
          <button
            type="button"
            onClick={() => {
              if (!isMobile && pinnedCollapsed) {
                setPinnedCollapsed(false);
                setHovered(false);
              }
            }}
            title={pinnedCollapsed ? 'Click logo to pin sidebar open' : undefined}
            className="text-left focus:outline-none overflow-hidden"
          >
            <BrandLogo size="sm" showName={!collapsed} darkSurface />
            {!collapsed && <p className="mt-1.5 truncate text-xs font-semibold text-cyan-400">/app/{slug}</p>}
          </button>

          {!isMobile && !collapsed && (
            <button
              type="button"
              onClick={() => {
                setPinnedCollapsed(true);
                setHovered(false);
              }}
              className="hidden lg:inline-flex shrink-0 rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-800 hover:text-white"
              title="Collapse Sidebar"
            >
              <PanelLeftClose className="h-4 w-4" />
            </button>
          )}
        </div>

        <nav
          onMouseEnter={() => {
            if (!isMobile && pinnedCollapsed) setHovered(true);
          }}
          className="sidebar-scroll flex-1 overflow-y-auto px-2.5 py-3 space-y-1"
        >
          {navItems.map((item) => {
            const Icon = item.icon;
            return (
              <NavLink
                key={item.to}
                to={item.to}
                end={item.end}
                onClick={() => setMobileOpen(false)}
                className={({ isActive }) =>
                  `flex items-center gap-3 rounded-xl px-3 py-2 text-xs font-medium transition ${
                    isActive
                      ? 'bg-gradient-to-r from-blue-600 to-violet-600 text-white shadow-sm'
                      : 'text-slate-400 hover:bg-slate-900 hover:text-white'
                  }`
                }
              >
                <Icon className="h-4 w-4 shrink-0" />
                {!collapsed && <span className="truncate">{item.label}</span>}
              </NavLink>
            );
          })}
        </nav>

        <div className="border-t border-slate-800 p-2.5 space-y-2">
          {!collapsed && (
            <div className="flex items-center gap-2 px-2 text-xs text-slate-400">
              <Building2 className="h-4 w-4 shrink-0 text-blue-400" />
              <span className="truncate font-medium text-slate-200">{activeBranchName}</span>
            </div>
          )}
          <button
            type="button"
            onClick={handleSignOut}
            className="flex w-full items-center gap-3 rounded-xl px-3 py-2 text-xs font-semibold text-rose-400 transition hover:bg-rose-500/10 hover:text-rose-300"
            title="Sign Out"
          >
            <LogOut className="h-4 w-4 shrink-0" />
            {!collapsed && <span>Sign Out</span>}
          </button>
        </div>
      </div>
    );
  };

  return (
    <TenantWorkspaceContext.Provider
      value={{
        slug,
        branches,
        setBranches,
        activeBranchId,
        setActiveBranchId,
        subscriptionStatus,
        daysRemaining,
        academicModel,
        setAcademicModel,
      }}
    >
      <div className="min-h-screen flex bg-slate-50">
        <aside
          className={`hidden lg:block relative shrink-0 transition-all duration-200 ${
            pinnedCollapsed ? 'w-16' : 'w-64'
          }`}
        >
          <div
            className={`fixed top-0 left-0 z-40 h-screen transition-all duration-200 ${
              isVisuallyCollapsed ? 'w-16' : 'w-64'
            } ${pinnedCollapsed && hovered ? 'shadow-2xl' : ''}`}
          >
            {renderSidebar(false)}
          </div>
        </aside>

        {mobileOpen && (
          <div className="fixed inset-0 z-50 flex lg:hidden">
            <div onClick={() => setMobileOpen(false)} className="fixed inset-0 bg-slate-950/50 backdrop-blur-sm" />
            <div className="relative z-10 w-64 h-full">{renderSidebar(true)}</div>
          </div>
        )}

        <div className="flex-1 flex flex-col min-w-0">
          {/* Subscription Status Banner */}
          {subscriptionStatus === 'trial' && (
            <div className="bg-gradient-to-r from-blue-600 to-violet-600 px-4 py-2 text-center text-xs font-medium text-white">
              7-Day Free Trial Active — <strong>{daysRemaining} day(s) remaining</strong>. Submit JazzCash, Easypaisa, or Bank Transfer to upgrade anytime.
            </div>
          )}
          {subscriptionStatus === 'grace_period' && (
            <div className="flex items-center justify-center gap-2 bg-amber-500 px-4 py-2 text-xs font-semibold text-white">
              <AlertTriangle className="h-4 w-4" />
              3-Day Grace Period Active — Renew within {daysRemaining} day(s) to avoid Read-Only mode.
            </div>
          )}
          {subscriptionStatus === 'read_only' && (
            <div className="flex items-center justify-center gap-2 bg-rose-600 px-4 py-2 text-xs font-semibold text-white">
              <Lock className="h-4 w-4" />
              Read-Only Mode Active — All records are safe and viewable, but creating/editing is disabled until payment verification.
            </div>
          )}

          {/* Top Bar with Branch Switcher */}
          <header className="sticky top-0 z-30 flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 bg-white/90 px-4 py-3 backdrop-blur-md sm:px-6">
            <div className="flex items-center gap-3">
              <button
                type="button"
                onClick={() => setMobileOpen((o) => !o)}
                className="lg:hidden rounded-lg p-2 text-slate-600 hover:bg-slate-100"
              >
                {mobileOpen ? <X className="h-5 w-5" /> : <Menu className="h-5 w-5" />}
              </button>
              <span className="font-display text-sm font-bold text-slate-900">Institution Workspace</span>
            </div>

            <div className="flex items-center gap-3">
              <div className="flex items-center gap-2">
                <span className="hidden sm:inline text-xs font-semibold text-slate-500">Branch:</span>
                <select
                  value={activeBranchId}
                  onChange={(e) => {
                    const val = e.target.value;
                    const next = val === 'all' ? 'all' : Number(val);
                    setActiveBranchId(next);
                    if (next === 'all') {
                      localStorage.removeItem('erp_active_branch_id');
                    } else {
                      localStorage.setItem('erp_active_branch_id', String(next));
                    }
                  }}
                  className="rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-800 focus:border-blue-600 focus:outline-none"
                >
                  <option value="all">All Branches</option>
                  {branches.map((b) => (
                    <option key={b.id} value={b.id}>
                      {b.name} {b.is_main ? '(Main)' : ''}
                    </option>
                  ))}
                </select>
              </div>
              <button type="button" className="rounded-xl border border-slate-200 p-2 text-slate-600 hover:bg-slate-50">
                <Bell className="h-4 w-4" />
              </button>
              <button
                type="button"
                onClick={handleSignOut}
                className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:border-rose-200 hover:bg-rose-50 hover:text-rose-600"
              >
                <LogOut className="h-3.5 w-3.5" />
                Sign Out
              </button>
            </div>
          </header>

          <main className="flex-1 p-4 sm:p-6">
            {subscriptionStatus === 'read_only' && !isSubscriptionRoute ? (
              <div className="space-y-4">
                <div className="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-xs text-rose-800 flex flex-wrap items-center justify-between gap-2">
                  <span>
                    <strong>Workspace Locked (Read-Only):</strong> You can view all existing records, but creating, editing, or deleting is disabled until renewal payment is verified.
                  </span>
                  <button
                    type="button"
                    onClick={() => navigate(`/app/${slug}/subscription`)}
                    className="rounded-lg bg-rose-600 px-3 py-1.5 font-semibold text-white hover:bg-rose-700"
                  >
                    Go to Subscription & Billing
                  </button>
                </div>
                <div className="pointer-events-none opacity-75">
                  <Outlet />
                </div>
                {renewOpen && (
                  <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-4 backdrop-blur-sm">
                    <form
                      onSubmit={(e) => {
                        e.preventDefault();
                        showToast('success', 'Renewal Submitted', `Ref ${renewRef}${renewReceipt ? ` (${renewReceipt.name})` : ''} sent for Super Admin verification.`);
                        setRenewOpen(false);
                        setRenewRef('');
                        setRenewReceipt(null);
                      }}
                      className="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl space-y-4 text-sm"
                    >
                      <h3 className="font-display text-lg font-bold text-slate-900">Submit Subscription Renewal Payment</h3>
                      <select value={renewMethod} onChange={(e) => setRenewMethod(e.target.value)} className="w-full rounded-xl border border-slate-300 px-3 py-2">
                        <option value="jazzcash">JazzCash</option>
                        <option value="easypaisa">Easypaisa</option>
                        <option value="bank_transfer">Bank Transfer</option>
                      </select>
                      <input required value={renewRef} onChange={(e) => setRenewRef(e.target.value)} placeholder="Transaction Reference *" className="w-full rounded-xl border border-slate-300 px-3 py-2" />
                      <div>
                        <label className="block text-xs font-semibold text-slate-700">Attach Receipt (Optional)</label>
                        <input type="file" accept="image/*,.pdf" onChange={(e) => setRenewReceipt(e.target.files?.[0] ?? null)} className="mt-1 w-full rounded-xl border border-dashed border-slate-300 p-2 text-xs" />
                      </div>
                      <div className="flex justify-end gap-2">
                        <button type="button" onClick={() => setRenewOpen(false)} className="rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold">Cancel</button>
                        <button type="submit" className="rounded-xl bg-blue-600 px-4 py-2 text-xs font-semibold text-white">Submit Payment</button>
                      </div>
                    </form>
                  </div>
                )}
              </div>
            ) : (
              <Outlet />
            )}
          </main>
        </div>
      </div>
    </TenantWorkspaceContext.Provider>
  );
};
