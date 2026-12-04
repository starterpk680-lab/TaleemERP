import React, { useState } from 'react';
import { Navigate, NavLink, Outlet, useNavigate } from 'react-router-dom';
import {
  LayoutDashboard,
  Building2,
  ClipboardCheck,
  Layers,
  CreditCard,
  BadgeCheck,
  BarChart3,
  Users,
  LifeBuoy,
  Megaphone,
  Bell,
  Globe,
  Palette,
  TicketPercent,
  FileBarChart2,
  History,
  Settings,
  UserCog,
  Database,
  Menu,
  X,
  PanelLeftClose,
  LogOut,
} from 'lucide-react';
import { BrandLogo } from '../../components/ui/BrandLogo';
import { apiClient } from '../../api/client';
import { useToast } from '../../context/ToastContext';

export const SUPER_ADMIN_NAV = [
  { to: '/admin', label: 'Dashboard', icon: LayoutDashboard, end: true },
  { to: '/admin/institutions', label: 'Institutions', icon: Building2 },
  { to: '/admin/applications', label: 'Institution Applications', icon: ClipboardCheck },
  { to: '/admin/plans', label: 'Subscription Plans', icon: Layers },
  { to: '/admin/subscriptions', label: 'Subscriptions', icon: CreditCard },
  { to: '/admin/payments', label: 'Payments & Verification', icon: BadgeCheck },
  { to: '/admin/analytics', label: 'Revenue Analytics', icon: BarChart3 },
  { to: '/admin/users', label: 'Users & Roles', icon: Users },
  { to: '/admin/tickets', label: 'Support Tickets', icon: LifeBuoy },
  { to: '/admin/announcements', label: 'Announcements', icon: Megaphone },
  { to: '/admin/notifications', label: 'Notifications', icon: Bell },
  { to: '/admin/cms', label: 'Website & CMS', icon: Globe },
  { to: '/admin/branding', label: 'Branding & Logo', icon: Palette },
  { to: '/admin/coupons', label: 'Coupons & Discounts', icon: TicketPercent },
  { to: '/admin/reports', label: 'Reports', icon: FileBarChart2 },
  { to: '/admin/backups', label: 'Data & Backups', icon: Database },
  { to: '/admin/logs', label: 'Activity Logs', icon: History },
  { to: '/admin/settings', label: 'Platform Settings', icon: Settings },
  { to: '/admin/profile', label: 'Profile & Security', icon: UserCog },
];

export const SuperAdminLayout: React.FC = () => {
  const [pinnedCollapsed, setPinnedCollapsed] = useState(false);
  const [hovered, setHovered] = useState(false);
  const [mobileOpen, setMobileOpen] = useState(false);
  const navigate = useNavigate();
  const { showToast } = useToast();

  const token = localStorage.getItem('erp_auth_token');
  const userRole = localStorage.getItem('erp_user_role');
  if (!token) {
    return <Navigate to="/login" replace />;
  }
  if (userRole && userRole !== 'super_admin') {
    return <Navigate to={localStorage.getItem('erp_dashboard_path') || '/app/demo-school'} replace />;
  }

  // Visually collapsed only when pinnedCollapsed is true AND mouse is not hovering
  const isVisuallyCollapsed = pinnedCollapsed && !hovered;

  const handleSignOut = async () => {
    await apiClient.post('/auth/logout').catch(() => {});
    localStorage.removeItem('erp_auth_token');
    localStorage.removeItem('erp_dashboard_path');
    localStorage.removeItem('erp_user_role');
    showToast('info', 'Signed Out', 'You have been signed out of Super Admin.');
    navigate('/login');
  };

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
            className="text-left focus:outline-none"
          >
            <BrandLogo size="sm" showName={!collapsed} darkSurface />
          </button>

          {!isMobile && !collapsed && (
            <button
              type="button"
              onClick={() => {
                setPinnedCollapsed(true);
                setHovered(false);
              }}
              className="hidden lg:inline-flex rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-800 hover:text-white"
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
          {SUPER_ADMIN_NAV.map((item) => {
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

        <div className="border-t border-slate-800 p-2.5">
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
    <div className="min-h-screen flex bg-slate-50">
      {/* Desktop Sidebar: layout width follows pinned state; hover-expand floats over content without shifting */}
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

      {/* Mobile Drawer */}
      {mobileOpen && (
        <div className="fixed inset-0 z-50 flex lg:hidden">
          <div onClick={() => setMobileOpen(false)} className="fixed inset-0 bg-slate-950/50 backdrop-blur-sm" />
          <div className="relative z-10 w-64 h-full">{renderSidebar(true)}</div>
        </div>
      )}

      {/* Main Content */}
      <div className="flex-1 flex flex-col min-w-0">
        <header className="sticky top-0 z-30 flex items-center justify-between border-b border-slate-200 bg-white/90 px-4 py-3 backdrop-blur-md sm:px-6">
          <div className="flex items-center gap-3">
            <button
              type="button"
              onClick={() => setMobileOpen((o) => !o)}
              className="lg:hidden rounded-lg p-2 text-slate-600 hover:bg-slate-100"
            >
              {mobileOpen ? <X className="h-5 w-5" /> : <Menu className="h-5 w-5" />}
            </button>
            <span className="font-display text-sm font-bold text-slate-900">Super Admin Control Panel</span>
          </div>
          <div className="flex items-center gap-3">
            <span className="rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-blue-700">
              Platform Owner
            </span>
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
          <Outlet />
        </main>
      </div>
    </div>
  );
};
