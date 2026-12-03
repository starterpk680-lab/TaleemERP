import React, { useState } from 'react';
import { Link, NavLink } from 'react-router-dom';
import { AnimatePresence, motion } from 'framer-motion';
import { Menu, X, ArrowRight } from 'lucide-react';
import { BrandLogo } from '../ui/BrandLogo';
import { useBranding } from '../../context/BrandingContext';

const NAV_LINKS = [
  { to: '/', label: 'Home' },
  { to: '/features', label: 'Features' },
  { to: '/solutions', label: 'Solutions' },
  { to: '/for-schools', label: 'For Schools' },
  { to: '/for-academies', label: 'For Academies' },
  { to: '/how-it-works', label: 'How It Works' },
  { to: '/pricing', label: 'Pricing' },
  { to: '/about', label: 'About Us' },
  { to: '/contact', label: 'Contact Us' },
];

export const PublicLayout: React.FC<{ children: React.ReactNode }> = ({ children }) => {
  const [mobileOpen, setMobileOpen] = useState(false);
  const { branding } = useBranding();
  const isLoggedIn = Boolean(localStorage.getItem('erp_auth_token'));
  const dashboardPath = localStorage.getItem('erp_dashboard_path') || '/app/demo-school';

  return (
    <div className="min-h-screen flex flex-col bg-slate-50 text-slate-900">
      <header className="sticky top-0 z-40 border-b border-slate-200/80 bg-white/90 backdrop-blur-md">
        <div className="mx-auto flex max-w-[1440px] items-center justify-between gap-4 px-4 py-3 sm:px-6 lg:px-8">
          <Link to="/" className="shrink-0">
            <BrandLogo size="md" />
          </Link>

          <nav className="hidden xl:flex items-center gap-4 text-[13px] font-medium text-slate-600">
            {NAV_LINKS.map((item) => (
              <NavLink
                key={item.to}
                to={item.to}
                className={({ isActive }) =>
                  `whitespace-nowrap transition hover:text-blue-600 ${isActive ? 'text-blue-600 font-semibold' : ''}`
                }
              >
                {item.label}
              </NavLink>
            ))}
          </nav>

          <div className="hidden md:flex ml-auto shrink-0 items-center gap-2.5 pl-4">
            <Link
              to={isLoggedIn ? dashboardPath : '/login'}
              className="whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-100"
            >
              {isLoggedIn ? 'Dashboard' : 'Login'}
            </Link>
            <Link
              to="/register-institution"
              className="inline-flex whitespace-nowrap items-center gap-1.5 rounded-lg bg-gradient-to-r from-blue-600 to-violet-600 px-3.5 py-2 text-sm font-semibold text-white shadow-sm transition hover:opacity-95"
            >
              Register Your Institution
              <ArrowRight className="h-4 w-4" />
            </Link>
          </div>

          <button
            type="button"
            onClick={() => setMobileOpen((v) => !v)}
            className="xl:hidden rounded-lg p-2 text-slate-600 hover:bg-slate-100"
            aria-label="Toggle Menu"
          >
            {mobileOpen ? <X className="h-6 w-6" /> : <Menu className="h-6 w-6" />}
          </button>
        </div>
      </header>

      {/* Slide-Over Mobile/Tablet Sidebar Drawer */}
      <AnimatePresence>
        {mobileOpen && (
          <div className="fixed inset-0 z-50 flex justify-end xl:hidden">
            <motion.div
              initial={{ opacity: 0 }}
              animate={{ opacity: 1 }}
              exit={{ opacity: 0 }}
              transition={{ duration: 0.2 }}
              onClick={() => setMobileOpen(false)}
              className="fixed inset-0 bg-slate-950/50 backdrop-blur-sm"
            />
            <motion.aside
              initial={{ x: '100%' }}
              animate={{ x: 0 }}
              exit={{ x: '100%' }}
              transition={{ duration: 0.25, ease: 'easeOut' }}
              className="relative z-10 flex h-full w-72 max-w-[85vw] flex-col bg-white shadow-2xl"
            >
              <div className="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                <BrandLogo size="sm" />
                <button
                  type="button"
                  onClick={() => setMobileOpen(false)}
                  className="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-slate-800"
                  aria-label="Close Menu"
                >
                  <X className="h-5 w-5" />
                </button>
              </div>

              <nav className="sidebar-scroll flex-1 overflow-y-auto px-4 py-4 space-y-1">
                {NAV_LINKS.map((item) => (
                  <NavLink
                    key={item.to}
                    to={item.to}
                    onClick={() => setMobileOpen(false)}
                    className={({ isActive }) =>
                      `block rounded-xl px-3.5 py-2.5 text-sm font-medium transition ${
                        isActive
                          ? 'bg-blue-50 text-blue-600 font-semibold'
                          : 'text-slate-700 hover:bg-slate-50'
                      }`
                    }
                  >
                    {item.label}
                  </NavLink>
                ))}
              </nav>

              <div className="border-t border-slate-200 p-4 space-y-2.5">
                <Link
                  to={isLoggedIn ? dashboardPath : '/login'}
                  onClick={() => setMobileOpen(false)}
                  className="block w-full rounded-xl border border-slate-200 px-4 py-2.5 text-center text-sm font-semibold text-slate-700 hover:bg-slate-50"
                >
                  {isLoggedIn ? 'Dashboard' : 'Login'}
                </Link>
                <Link
                  to="/register-institution"
                  onClick={() => setMobileOpen(false)}
                  className="flex w-full items-center justify-center gap-1.5 rounded-xl bg-gradient-to-r from-blue-600 to-violet-600 px-4 py-2.5 text-center text-sm font-semibold text-white shadow-sm"
                >
                  Register Your Institution
                  <ArrowRight className="h-4 w-4" />
                </Link>
              </div>
            </motion.aside>
          </div>
        )}
      </AnimatePresence>

      <main className="flex-1">{children}</main>

      <footer className="bg-slate-950 text-slate-300">
        <div className="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
          <div className="grid grid-cols-1 gap-8 md:grid-cols-4">
            <div className="space-y-3">
              <BrandLogo size="md" darkSurface />
              <p className="text-sm text-slate-400">{branding.tagline}</p>
            </div>
            <div>
              <h4 className="font-display text-sm font-semibold text-white">Product</h4>
              <ul className="mt-3 space-y-2 text-sm text-slate-400">
                <li><Link to="/features" className="hover:text-white">Features</Link></li>
                <li><Link to="/for-schools" className="hover:text-white">For Schools</Link></li>
                <li><Link to="/for-academies" className="hover:text-white">For Academies</Link></li>
                <li><Link to="/pricing" className="hover:text-white">Pricing (Request Quote)</Link></li>
              </ul>
            </div>
            <div>
              <h4 className="font-display text-sm font-semibold text-white">Company</h4>
              <ul className="mt-3 space-y-2 text-sm text-slate-400">
                <li><Link to="/about" className="hover:text-white">About Us</Link></li>
                <li><Link to="/how-it-works" className="hover:text-white">How It Works</Link></li>
                <li><Link to="/contact" className="hover:text-white">Contact Us</Link></li>
                <li><Link to="/register-institution" className="hover:text-white">Register Institution</Link></li>
              </ul>
            </div>
            <div>
              <h4 className="font-display text-sm font-semibold text-white">Legal</h4>
              <ul className="mt-3 space-y-2 text-sm text-slate-400">
                <li><Link to="/privacy-policy" className="hover:text-white">Privacy Policy</Link></li>
                <li><Link to="/terms" className="hover:text-white">Terms &amp; Conditions</Link></li>
                <li><Link to="/refund-policy" className="hover:text-white">Refund Policy</Link></li>
              </ul>
            </div>
          </div>
          <div className="mt-10 border-t border-slate-800 pt-6 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs text-slate-500">
            <p>&copy; {new Date().getFullYear()} {branding.platform_name}. All rights reserved.</p>
            <p>Multi-Tenant School &amp; Academy Management ERP</p>
          </div>
        </div>
      </footer>
    </div>
  );
};
