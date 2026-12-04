import React, { useState } from 'react';
import {
  Eye,
  EyeOff,
  Plus,
  Save,
  ArrowUp,
  ArrowDown,
  Shield,
  MessageSquare,
  CheckCheck,
  Download,
  Printer,
  Send,
  KeyRound,
} from 'lucide-react';
import { useToast } from '../../context/ToastContext';
import { DataTable, Column } from '../../components/ui/DataTable';
import { AnimatedModal } from '../../components/ui/MotionPrimitives';
import { MOCK_INSTITUTIONS } from './superAdminMockData';
import { useLiveModuleState } from '../../hooks/useLiveModuleState';

const INITIAL_CMS_SECTIONS = [
  { key: 'hero', title: 'Hero Section', subtitle: 'Manage Your Entire School or Academy From One Powerful Platform.', visible: true, order: 1 },
  { key: 'trust_stats', title: 'Trust & Statistics', subtitle: 'Platform Capacity & Illustrative Demo Benchmarks', visible: true, order: 2 },
  { key: 'problem_solution', title: 'Problem & Solution', subtitle: 'Built to Eliminate Daily Administrative Chaos', visible: true, order: 3 },
  { key: 'features', title: 'Features Overview', subtitle: 'Everything Your Institution Needs', visible: true, order: 4 },
  { key: 'solutions', title: 'Separate Solutions', subtitle: 'Schools, Academies, Coaching & Tuition Centres', visible: true, order: 5 },
  { key: 'dashboard_preview', title: 'Dashboard Preview', subtitle: 'Interactive Demo Workspace Preview', visible: true, order: 6 },
  { key: 'benefits', title: 'Benefits Section', subtitle: 'Why Institutions Choose Us', visible: true, order: 7 },
  { key: 'how_it_works', title: 'How It Works', subtitle: '7-Step Onboarding Journey', visible: true, order: 8 },
  { key: 'pricing', title: 'Pricing Section', subtitle: 'Contact for Quote Plans', visible: true, order: 9 },
  { key: 'testimonials', title: 'Testimonials', subtitle: 'Illustrative Placeholder Testimonials', visible: true, order: 10 },
  { key: 'faq', title: 'FAQ Section', subtitle: 'Frequently Asked Questions', visible: true, order: 11 },
  { key: 'footer', title: 'Footer & Legal Links', subtitle: 'Privacy, Terms & Refund Policy', visible: true, order: 12 },
];

const ALL_ERP_FEATURES = [
  'Students & 7-Step Admissions',
  'Staff HR & Monthly Payroll',
  'PKR Fee Ledger & Challans',
  'Attendance & Leave Requests',
  'Exams & Bilingual Paper Generator',
  'Timetable & Homework',
  'Parent & Student Portals',
  'Library, Inventory & Transport',
  'Reports & Exports',
];

export const CmsManagementPage: React.FC = () => {
  const { showToast } = useToast();
  const [sections, setSections] = useLiveModuleState('super_admin', 'cms_sections', INITIAL_CMS_SECTIONS);
  const [editingKey, setEditingKey] = useState<string>('hero');

  const current = sections.find((s) => s.key === editingKey) ?? sections[0];

  const moveOrder = (idx: number, dir: -1 | 1) => {
    const target = idx + dir;
    if (target < 0 || target >= sections.length) return;
    const next = [...sections];
    [next[idx], next[target]] = [next[target], next[idx]];
    setSections(next.map((s, i) => ({ ...s, order: i + 1 })));
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="font-display text-2xl font-bold text-slate-900">Website &amp; CMS Management (12 Sections)</h1>
          <p className="text-sm text-slate-500">Edit headings, toggle visibility, reorder homepage sections, and publish.</p>
        </div>
        <button
          type="button"
          onClick={() => showToast('success', 'CMS Published', 'Homepage sections and order saved.')}
          className="inline-flex items-center gap-2 rounded-xl bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700"
        >
          <Save className="h-4 w-4" /> Publish Changes
        </button>
      </div>

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm space-y-2">
          <h2 className="font-display text-sm font-bold text-slate-800 px-2">Homepage Sections</h2>
          {sections.map((sec, idx) => (
            <div
              key={sec.key}
              className={`flex items-center justify-between rounded-xl px-3 py-2 text-xs ${
                editingKey === sec.key ? 'bg-blue-50 text-blue-700 font-semibold' : 'hover:bg-slate-50 text-slate-700'
              }`}
            >
              <button type="button" onClick={() => setEditingKey(sec.key)} className="text-left flex-1 truncate">
                {sec.order}. {sec.title}
              </button>
              <div className="flex items-center gap-1">
                <button type="button" onClick={() => moveOrder(idx, -1)} className="p-1 hover:text-blue-600">
                  <ArrowUp className="h-3.5 w-3.5" />
                </button>
                <button type="button" onClick={() => moveOrder(idx, 1)} className="p-1 hover:text-blue-600">
                  <ArrowDown className="h-3.5 w-3.5" />
                </button>
                <button
                  type="button"
                  onClick={() =>
                    setSections((prev) => prev.map((s) => (s.key === sec.key ? { ...s, visible: !s.visible } : s)))
                  }
                  className="p-1"
                  title="Toggle Visibility"
                >
                  {sec.visible ? <Eye className="h-3.5 w-3.5 text-emerald-600" /> : <EyeOff className="h-3.5 w-3.5 text-slate-400" />}
                </button>
              </div>
            </div>
          ))}
        </div>

        <div className="lg:col-span-2 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm space-y-4">
          <h2 className="font-display text-lg font-bold text-slate-900">Editing: {current.title}</h2>
          <div>
            <label className="block text-xs font-semibold text-slate-700">Section Heading</label>
            <input
              value={current.title}
              onChange={(e) =>
                setSections((prev) => prev.map((s) => (s.key === current.key ? { ...s, title: e.target.value } : s)))
              }
              className="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm"
            />
          </div>
          <div>
            <label className="block text-xs font-semibold text-slate-700">Subtitle / Description</label>
            <textarea
              rows={3}
              value={current.subtitle}
              onChange={(e) =>
                setSections((prev) => prev.map((s) => (s.key === current.key ? { ...s, subtitle: e.target.value } : s)))
              }
              className="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm"
            />
          </div>
          <div className="rounded-xl border border-dashed border-slate-300 bg-slate-50 p-4">
            <p className="text-xs font-semibold uppercase text-slate-500">Live Preview</p>
            <p className="mt-1 font-display text-lg font-bold text-slate-900">{current.title}</p>
            <p className="mt-1 text-sm text-slate-600">{current.subtitle}</p>
          </div>
        </div>
      </div>
    </div>
  );
};

export const SuperAdminOperationsPage: React.FC<{
  section:
    | 'users'
    | 'tickets'
    | 'announcements'
    | 'notifications'
    | 'coupons'
    | 'reports'
    | 'logs'
    | 'settings'
    | 'profile';
}> = ({ section }) => {
  const { showToast } = useToast();

  // 1. Users & Feature Permissions per Institution/Admin
  const [users, setUsers] = useLiveModuleState('super_admin', 'users', [
    { id: 1, name: 'Platform Super Admin', email: 'admin@trafiloop.org', role: 'Super Admin', institution: 'Platform Owner', active: true, allowedFeatures: [...ALL_ERP_FEATURES] },
    { id: 2, name: 'Ayesha Siddiqui', email: 'ayesha@citygrammar.pk', role: 'Institution Owner', institution: 'City Grammar School', active: true, allowedFeatures: [...ALL_ERP_FEATURES] },
    { id: 3, name: 'Tariq Jamil', email: 'info@beaconlight.pk', role: 'Institution Owner', institution: 'Beacon Light Academy', active: true, allowedFeatures: ALL_ERP_FEATURES.slice(0, 6) },
    { id: 4, name: 'Kamran Malik', email: 'kamran@iqracoaching.pk', role: 'Institution Admin', institution: 'Iqra Coaching Centre', active: true, allowedFeatures: ALL_ERP_FEATURES.slice(0, 5) },
  ]);
  const [featureModalUser, setFeatureModalUser] = useState<typeof users[number] | null>(null);

  // 2. Support Tickets
  const [tickets, setTickets] = useLiveModuleState('super_admin', 'tickets', [
    { id: 101, institution: 'City Grammar School', subject: 'Need help importing 400 students from Excel', priority: 'high', status: 'open', updated: '2026-12-03', replies: [{ sender: 'Ayesha Siddiqui', msg: 'Please share the CSV column mapping guide.' }] },
    { id: 102, institution: 'Beacon Light Academy', subject: 'Urdu Nastaliq font check in Paper Generator', priority: 'medium', status: 'in_progress', updated: '2026-12-02', replies: [{ sender: 'Tariq Jamil', msg: 'How do we toggle bilingual mode?' }] },
    { id: 103, institution: 'Iqra Coaching Centre', subject: 'JazzCash payment verification', priority: 'urgent', status: 'resolved', updated: '2026-12-01', replies: [{ sender: 'Platform Super Admin', msg: 'Payment verified and extended.' }] },
  ]);
  const [ticketFilter, setTicketFilter] = useState('all');
  const [activeTicket, setActiveTicket] = useState<typeof tickets[number] | null>(null);
  const [ticketReply, setTicketReply] = useState('');
  const [ticketStatus, setTicketStatus] = useState('in_progress');

  // 3. Notifications
  const [notifications, setNotifications] = useLiveModuleState('super_admin', 'notifications', [
    { id: 1, target: 'City Grammar School', title: 'Trial Expiring Soon', message: 'Your 7-day free trial expires in 2 days.', unread: true, date: '2026-12-03 14:20' },
    { id: 2, target: 'All Institutions', title: 'Bilingual Paper Generator Live', message: 'Urdu + English A4 PDF generation is now available.', unread: false, date: '2026-12-02 10:00' },
  ]);
  const [notifForm, setNotifForm] = useState({ target: 'All Institutions', title: '', message: '' });

  // 4. Coupons & Announcements
  const [couponCode, setCouponCode] = useState('');
  const [coupons, setCoupons] = useLiveModuleState('super_admin', 'coupons', [
    { code: 'LAUNCH20', type: 'percent', value: 20, active: true },
    { code: 'ACADEMY500', type: 'fixed', value: 500, active: true },
  ]);
  const [announcementTitle, setAnnouncementTitle] = useState('');
  const [announcements, setAnnouncements] = useLiveModuleState('super_admin', 'announcements', [
    { id: 1, title: 'Scheduled Maintenance Window', body: 'Sunday 2:00 AM PKT (15 mins)', audience: 'all' },
  ]);

  // 5. Activity & Audit Logs
  const [logActionFilter, setLogActionFilter] = useState('all');
  const logs = [
    { id: 1, time: '2026-12-03 17:45', actor: 'admin@trafiloop.org', action: 'approve', entity: 'InstitutionApplication', details: 'Approved City Grammar School (7d Trial)', ip: '192.168.1.10' },
    { id: 2, time: '2026-12-03 16:10', actor: 'admin@trafiloop.org', action: 'update', entity: 'PlatformBranding', details: 'Updated platform logo & cache-buster v2', ip: '192.168.1.10' },
    { id: 3, time: '2026-12-03 15:02', actor: 'ayesha@citygrammar.pk', action: 'login', entity: 'UserSession', details: 'Successful login', ip: '103.255.4.12' },
    { id: 4, time: '2026-12-02 19:30', actor: 'admin@trafiloop.org', action: 'approve', entity: 'SubscriptionPayment', details: 'Verified HBL-20261130-09 (PKR 90,000)', ip: '192.168.1.10' },
  ];

  // 6. Platform Settings
  const [settings, setSettings] = useLiveModuleState('super_admin', 'platform_settings', {
    jazzcash: '0300-0000000 (Account Title: TaleemERP)',
    easypaisa: '0345-0000000 (Account Title: TaleemERP)',
    bank: 'HBL IBAN: PK00HABB0000000000000000',
    trial_days: 7,
    grace_days: 3,
    smtp_host: 'smtp.hostinger.com',
    smtp_port: '465',
    from_email: 'noreply@trafiloop.org',
  });

  // 7. Profile & Security
  const [profile, setProfile] = useLiveModuleState('super_admin', 'profile', {
    name: 'Platform Super Admin',
    email: 'admin@trafiloop.org',
    phone: '0300-0000000',
    twoFactor: false,
    newPassword: '',
    confirmPassword: '',
  });

  if (section === 'users') {
    const columns: Column<typeof users[number]>[] = [
      {
        key: 'name',
        header: 'User / Admin',
        sortable: true,
        sortValue: (r) => r.name,
        render: (r) => (
          <div>
            <p className="font-semibold text-slate-900">{r.name}</p>
            <p className="text-xs text-slate-500">{r.email}</p>
          </div>
        ),
      },
      { key: 'institution', header: 'Institution', render: (r) => r.institution },
      { key: 'role', header: 'Role', render: (r) => <span className="rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-semibold text-blue-700">{r.role}</span> },
      { key: 'allowedFeatures', header: 'Allowed Features', render: (r) => <span className="text-xs font-medium text-slate-600">{r.allowedFeatures.length} / {ALL_ERP_FEATURES.length} enabled</span> },
      {
        key: 'actions',
        header: 'Manage Access',
        render: (r) => (
          <div className="flex items-center gap-2 whitespace-nowrap">
            <button
              type="button"
              onClick={() => setFeatureModalUser(r)}
              className="inline-flex items-center gap-1 rounded-lg bg-blue-600 px-2.5 py-1 text-xs font-semibold text-white hover:bg-blue-700"
            >
              <Shield className="h-3.5 w-3.5" /> Assign Features
            </button>
            <button
              type="button"
              onClick={() => {
                setUsers((prev) => prev.map((u) => (u.id === r.id ? { ...u, active: !u.active } : u)));
                showToast('info', 'User Status', `${r.name} ${r.active ? 'deactivated' : 'activated'}.`);
              }}
              className={`rounded-lg px-2.5 py-1 text-xs font-semibold ${r.active ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'}`}
            >
              {r.active ? 'Active' : 'Inactive'}
            </button>
          </div>
        ),
      },
    ];

    return (
      <div className="space-y-5">
        <div>
          <h1 className="font-display text-2xl font-bold text-slate-900">Users, Roles &amp; Feature Permissions</h1>
          <p className="text-sm text-slate-500">Select any registered school admin or user to allow or restrict specific ERP modules.</p>
        </div>
        <DataTable
          data={users}
          columns={columns}
          searchPlaceholder="Search user, email, or institution..."
          searchFilter={(r, q) => r.name.toLowerCase().includes(q) || r.email.toLowerCase().includes(q) || r.institution.toLowerCase().includes(q)}
        />
        <AnimatedModal open={!!featureModalUser} onClose={() => setFeatureModalUser(null)} title="Configure Allowed ERP Features">
          {featureModalUser && (
            <div className="space-y-4 text-sm">
              <p className="text-xs text-slate-600">
                Configuring module access for <strong>{featureModalUser.name}</strong> ({featureModalUser.institution})
              </p>
              <div className="space-y-2 max-h-64 overflow-y-auto pr-1">
                {ALL_ERP_FEATURES.map((feat) => {
                  const checked = featureModalUser.allowedFeatures.includes(feat);
                  return (
                    <label key={feat} className="flex items-center justify-between rounded-xl border border-slate-200 px-3 py-2 text-xs cursor-pointer hover:bg-slate-50">
                      <span className="font-medium text-slate-800">{feat}</span>
                      <input
                        type="checkbox"
                        checked={checked}
                        onChange={() => {
                          const nextFeatures = checked
                            ? featureModalUser.allowedFeatures.filter((f) => f !== feat)
                            : [...featureModalUser.allowedFeatures, feat];
                          setFeatureModalUser({ ...featureModalUser, allowedFeatures: nextFeatures });
                        }}
                      />
                    </label>
                  );
                })}
              </div>
              <button
                type="button"
                onClick={() => {
                  setUsers((prev) => prev.map((u) => (u.id === featureModalUser.id ? featureModalUser : u)));
                  showToast('success', 'Permissions Saved', `Updated allowed features for ${featureModalUser.name}.`);
                  setFeatureModalUser(null);
                }}
                className="w-full rounded-xl bg-blue-600 py-2.5 text-xs font-semibold text-white hover:bg-blue-700"
              >
                Save Feature Permissions
              </button>
            </div>
          )}
        </AnimatedModal>
      </div>
    );
  }

  if (section === 'tickets') {
    const filteredTickets = ticketFilter === 'all' ? tickets : tickets.filter((t) => t.status === ticketFilter);
    return (
      <div className="space-y-5">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h1 className="font-display text-2xl font-bold text-slate-900">Support Tickets</h1>
            <p className="text-sm text-slate-500">Review, reply to, and resolve institution support requests.</p>
          </div>
          <select value={ticketFilter} onChange={(e) => setTicketFilter(e.target.value)} className="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold">
            <option value="all">All Statuses</option>
            <option value="open">Open</option>
            <option value="in_progress">In Progress</option>
            <option value="resolved">Resolved</option>
          </select>
        </div>

        <div className="space-y-3">
          {filteredTickets.map((t) => (
            <div key={t.id} className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
              <div>
                <p className="font-semibold text-slate-900">#{t.id} — {t.subject}</p>
                <p className="text-xs text-slate-500">{t.institution} • Priority: <strong className="uppercase">{t.priority}</strong> • Updated {t.updated}</p>
              </div>
              <div className="flex items-center gap-2">
                <span className={`rounded-full px-2.5 py-0.5 text-xs font-semibold capitalize ${t.status === 'resolved' ? 'bg-emerald-100 text-emerald-700' : t.status === 'in_progress' ? 'bg-blue-100 text-blue-700' : 'bg-amber-100 text-amber-700'}`}>
                  {t.status.replace('_', ' ')}
                </span>
                <button
                  type="button"
                  onClick={() => {
                    setActiveTicket(t);
                    setTicketStatus(t.status);
                  }}
                  className="inline-flex items-center gap-1 rounded-xl bg-blue-600 px-3 py-1.5 text-xs font-semibold text-white"
                >
                  <MessageSquare className="h-3.5 w-3.5" /> Reply
                </button>
              </div>
            </div>
          ))}
        </div>

        <AnimatedModal open={!!activeTicket} onClose={() => setActiveTicket(null)} title={`Ticket #${activeTicket?.id} Conversation`}>
          {activeTicket && (
            <div className="space-y-4 text-sm">
              <div className="space-y-2 max-h-48 overflow-y-auto">
                {activeTicket.replies.map((r, i) => (
                  <div key={i} className="rounded-xl bg-slate-50 p-3 border border-slate-100 text-xs">
                    <p className="font-bold text-slate-800">{r.sender}</p>
                    <p className="mt-0.5 text-slate-600">{r.msg}</p>
                  </div>
                ))}
              </div>
              <select value={ticketStatus} onChange={(e) => setTicketStatus(e.target.value)} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs">
                <option value="open">Open</option>
                <option value="in_progress">In Progress</option>
                <option value="resolved">Resolved</option>
                <option value="closed">Closed</option>
              </select>
              <textarea rows={3} value={ticketReply} onChange={(e) => setTicketReply(e.target.value)} placeholder="Type your reply..." className="w-full rounded-xl border border-slate-300 p-2.5 text-sm" />
              <button
                type="button"
                onClick={() => {
                  if (!ticketReply.trim()) return;
                  setTickets((prev) =>
                    prev.map((t) =>
                      t.id === activeTicket.id
                        ? { ...t, status: ticketStatus, replies: [...t.replies, { sender: 'Platform Super Admin', msg: ticketReply }] }
                        : t,
                    ),
                  );
                  showToast('success', 'Reply Sent', `Ticket #${activeTicket.id} updated.`);
                  setTicketReply('');
                  setActiveTicket(null);
                }}
                className="w-full rounded-xl bg-blue-600 py-2.5 text-xs font-semibold text-white"
              >
                Send Reply &amp; Update Status
              </button>
            </div>
          )}
        </AnimatedModal>
      </div>
    );
  }

  if (section === 'notifications') {
    return (
      <div className="space-y-6 max-w-4xl">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h1 className="font-display text-2xl font-bold text-slate-900">Platform Notifications</h1>
            <p className="text-sm text-slate-500">Send targeted alerts and review system notifications.</p>
          </div>
          <button
            type="button"
            onClick={() => {
              setNotifications((prev) => prev.map((n) => ({ ...n, unread: false })));
              showToast('info', 'All Read', 'Marked all notifications as read.');
            }}
            className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700"
          >
            <CheckCheck className="h-4 w-4" /> Mark All Read
          </button>
        </div>

        <form
          onSubmit={(e) => {
            e.preventDefault();
            if (!notifForm.title.trim()) return;
            setNotifications((prev) => [
              { id: Date.now(), ...notifForm, unread: true, date: new Date().toISOString().slice(0, 16).replace('T', ' ') },
              ...prev,
            ]);
            setNotifForm({ target: 'All Institutions', title: '', message: '' });
            showToast('success', 'Notification Sent', 'Delivered to target workspace(s).');
          }}
          className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm space-y-3"
        >
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <select value={notifForm.target} onChange={(e) => setNotifForm({ ...notifForm, target: e.target.value })} className="rounded-xl border border-slate-300 px-3 py-2 text-sm">
              <option value="All Institutions">All Institutions</option>
              {MOCK_INSTITUTIONS.map((i) => <option key={i.id} value={i.name}>{i.name}</option>)}
            </select>
            <input required value={notifForm.title} onChange={(e) => setNotifForm({ ...notifForm, title: e.target.value })} placeholder="Notification Title *" className="rounded-xl border border-slate-300 px-3 py-2 text-sm" />
          </div>
          <div className="flex gap-2">
            <input required value={notifForm.message} onChange={(e) => setNotifForm({ ...notifForm, message: e.target.value })} placeholder="Message body..." className="flex-1 rounded-xl border border-slate-300 px-3 py-2 text-sm" />
            <button type="submit" className="inline-flex items-center gap-1.5 rounded-xl bg-blue-600 px-4 py-2 text-xs font-semibold text-white">
              <Send className="h-3.5 w-3.5" /> Send
            </button>
          </div>
        </form>

        <div className="space-y-2.5">
          {notifications.map((n) => (
            <div key={n.id} className={`rounded-2xl border p-4 shadow-sm ${n.unread ? 'border-blue-200 bg-blue-50/40' : 'border-slate-200 bg-white'}`}>
              <div className="flex items-center justify-between text-xs text-slate-500">
                <span className="font-semibold text-blue-700">{n.target}</span>
                <span>{n.date}</span>
              </div>
              <p className="mt-1 font-semibold text-slate-900 text-sm">{n.title}</p>
              <p className="text-xs text-slate-600">{n.message}</p>
            </div>
          ))}
        </div>
      </div>
    );
  }

  if (section === 'reports') {
    const exportCsv = () => {
      const header = 'Institution,Slug,Type,City,Plan,Fee PKR,Cycle,Status\n';
      const rows = MOCK_INSTITUTIONS.map((i) => `"${i.name}",${i.slug},${i.type},${i.city},${i.plan_name},${i.custom_fee_pkr},${i.billing_cycle},${i.subscription_status}`).join('\n');
      const blob = new Blob([header + rows], { type: 'text/csv;charset=utf-8;' });
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = 'super-admin-institutions-report.csv';
      a.click();
      showToast('success', 'CSV Downloaded', 'Institutions & Revenue report exported.');
    };

    return (
      <div className="space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h1 className="font-display text-2xl font-bold text-slate-900">Revenue &amp; Institution Reports</h1>
            <p className="text-sm text-slate-500">Export platform-wide PKR billing and institution status reports.</p>
          </div>
          <div className="flex gap-2">
            <button type="button" onClick={exportCsv} className="inline-flex items-center gap-1.5 rounded-xl bg-blue-600 px-4 py-2 text-xs font-semibold text-white">
              <Download className="h-4 w-4" /> Export CSV
            </button>
            <button type="button" onClick={() => window.print()} className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700">
              <Printer className="h-4 w-4" /> Print PDF
            </button>
          </div>
        </div>
        <div className="rounded-2xl border border-slate-200 bg-white overflow-hidden shadow-sm">
          <table className="w-full text-left text-sm">
            <thead className="bg-slate-50 text-xs font-semibold uppercase text-slate-500">
              <tr>
                <th className="px-4 py-3">Institution</th>
                <th className="px-4 py-3">City</th>
                <th className="px-4 py-3">Plan</th>
                <th className="px-4 py-3">Fee (PKR)</th>
                <th className="px-4 py-3">State</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {MOCK_INSTITUTIONS.map((i) => (
                <tr key={i.id}>
                  <td className="px-4 py-2.5 font-semibold text-slate-900">{i.name}</td>
                  <td className="px-4 py-2.5">{i.city}</td>
                  <td className="px-4 py-2.5">{i.plan_name}</td>
                  <td className="px-4 py-2.5 font-semibold">Rs. {i.custom_fee_pkr.toLocaleString()} ({i.billing_cycle})</td>
                  <td className="px-4 py-2.5 capitalize">{i.subscription_status}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>
    );
  }

  if (section === 'logs') {
    const filteredLogs = logActionFilter === 'all' ? logs : logs.filter((l) => l.action === logActionFilter);
    return (
      <div className="space-y-5">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h1 className="font-display text-2xl font-bold text-slate-900">System Activity &amp; Audit Logs</h1>
            <p className="text-sm text-slate-500">Immutable record of approvals, updates, payments, and logins.</p>
          </div>
          <select value={logActionFilter} onChange={(e) => setLogActionFilter(e.target.value)} className="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold">
            <option value="all">All Actions</option>
            <option value="approve">Approve</option>
            <option value="update">Update</option>
            <option value="login">Login</option>
          </select>
        </div>
        <div className="rounded-2xl border border-slate-200 bg-white overflow-hidden shadow-sm">
          <table className="w-full text-left text-sm">
            <thead className="bg-slate-50 text-xs font-semibold uppercase text-slate-500">
              <tr>
                <th className="px-4 py-3">Timestamp</th>
                <th className="px-4 py-3">Actor</th>
                <th className="px-4 py-3">Action</th>
                <th className="px-4 py-3">Details</th>
                <th className="px-4 py-3">IP</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {filteredLogs.map((l) => (
                <tr key={l.id}>
                  <td className="px-4 py-2.5 text-xs text-slate-500 whitespace-nowrap">{l.time}</td>
                  <td className="px-4 py-2.5 font-medium text-slate-900">{l.actor}</td>
                  <td className="px-4 py-2.5"><span className="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold uppercase">{l.action}</span></td>
                  <td className="px-4 py-2.5 text-slate-600">{l.details}</td>
                  <td className="px-4 py-2.5 font-mono text-xs text-slate-500">{l.ip}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>
    );
  }

  if (section === 'coupons') {
    return (
      <div className="space-y-5">
        <h1 className="font-display text-2xl font-bold text-slate-900">Coupons &amp; Discounts</h1>
        <div className="flex gap-2">
          <input
            value={couponCode}
            onChange={(e) => setCouponCode(e.target.value.toUpperCase())}
            placeholder="COUPON CODE (e.g. RAMZAN25)"
            className="rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm"
          />
          <button
            type="button"
            onClick={() => {
              if (!couponCode.trim()) return;
              setCoupons((c) => [...c, { code: couponCode, type: 'percent', value: 15, active: true }]);
              setCouponCode('');
              showToast('success', 'Coupon Created', 'Discount coupon is now active.');
            }}
            className="inline-flex items-center gap-1.5 rounded-xl bg-blue-600 px-4 py-2 text-sm font-semibold text-white"
          >
            <Plus className="h-4 w-4" /> Create Coupon
          </button>
        </div>
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
          {coupons.map((c) => (
            <div key={c.code} className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
              <p className="font-display text-lg font-bold text-blue-600">{c.code}</p>
              <p className="text-xs text-slate-600">
                {c.type === 'percent' ? `${c.value}% Off` : `PKR ${c.value} Off`}
              </p>
            </div>
          ))}
        </div>
      </div>
    );
  }

  if (section === 'announcements') {
    return (
      <div className="space-y-5 max-w-3xl">
        <h1 className="font-display text-2xl font-bold text-slate-900">Platform Announcements</h1>
        <div className="flex gap-2">
          <input
            value={announcementTitle}
            onChange={(e) => setAnnouncementTitle(e.target.value)}
            placeholder="Announcement headline..."
            className="flex-1 rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm"
          />
          <button
            type="button"
            onClick={() => {
              if (!announcementTitle.trim()) return;
              setAnnouncements((a) => [{ id: Date.now(), title: announcementTitle, body: 'Published to all institutions.', audience: 'all' }, ...a]);
              setAnnouncementTitle('');
              showToast('success', 'Published', 'Announcement sent to all workspaces.');
            }}
            className="rounded-xl bg-blue-600 px-4 py-2 text-sm font-semibold text-white"
          >
            Publish
          </button>
        </div>
        <div className="space-y-3">
          {announcements.map((a) => (
            <div key={a.id} className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
              <p className="font-semibold text-slate-900">{a.title}</p>
              <p className="text-xs text-slate-600 mt-1">{a.body}</p>
            </div>
          ))}
        </div>
      </div>
    );
  }

  if (section === 'settings') {
    return (
      <div className="max-w-3xl space-y-5">
        <h1 className="font-display text-2xl font-bold text-slate-900">Platform Settings &amp; Payment Instructions</h1>
        <div className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm space-y-4">
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
              <label className="block text-xs font-semibold text-slate-700">Free Trial Days (Post-Approval)</label>
              <input type="number" value={settings.trial_days} onChange={(e) => setSettings({ ...settings, trial_days: Number(e.target.value) })} className="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm" />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700">Grace Period Days</label>
              <input type="number" value={settings.grace_days} onChange={(e) => setSettings({ ...settings, grace_days: Number(e.target.value) })} className="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm" />
            </div>
          </div>
          <div>
            <label className="block text-xs font-semibold text-slate-700">JazzCash Account Details</label>
            <input value={settings.jazzcash} onChange={(e) => setSettings({ ...settings, jazzcash: e.target.value })} className="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm" />
          </div>
          <div>
            <label className="block text-xs font-semibold text-slate-700">Easypaisa Account Details</label>
            <input value={settings.easypaisa} onChange={(e) => setSettings({ ...settings, easypaisa: e.target.value })} className="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm" />
          </div>
          <div>
            <label className="block text-xs font-semibold text-slate-700">Bank Transfer (IBAN)</label>
            <input value={settings.bank} onChange={(e) => setSettings({ ...settings, bank: e.target.value })} className="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm" />
          </div>
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-3 border-t border-slate-100 pt-4">
            <div>
              <label className="block text-xs font-semibold text-slate-700">SMTP Host</label>
              <input value={settings.smtp_host} onChange={(e) => setSettings({ ...settings, smtp_host: e.target.value })} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-xs" />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700">SMTP Port</label>
              <input value={settings.smtp_port} onChange={(e) => setSettings({ ...settings, smtp_port: e.target.value })} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-xs" />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700">From Email</label>
              <input value={settings.from_email} onChange={(e) => setSettings({ ...settings, from_email: e.target.value })} className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-xs" />
            </div>
          </div>
          <button
            type="button"
            onClick={() => showToast('success', 'Settings Saved', 'Payment instructions, SMTP, and trial/grace rules updated.')}
            className="rounded-xl bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-blue-700"
          >
            Save Platform Settings
          </button>
        </div>
      </div>
    );
  }

  // Profile & Security
  return (
    <div className="max-w-3xl space-y-6">
      <div>
        <h1 className="font-display text-2xl font-bold text-slate-900">Super Admin Profile &amp; Security</h1>
        <p className="text-sm text-slate-500">Manage account details, two-factor authentication, and password.</p>
      </div>
      <form
        onSubmit={(e) => {
          e.preventDefault();
          if (profile.newPassword && profile.newPassword !== profile.confirmPassword) {
            showToast('error', 'Mismatch', 'New passwords do not match.');
            return;
          }
          showToast('success', 'Profile Updated', 'Your Super Admin profile & security settings are saved.');
          setProfile((p) => ({ ...p, newPassword: '', confirmPassword: '' }));
        }}
        className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm space-y-4 text-sm"
      >
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <div>
            <label className="block text-xs font-semibold text-slate-700">Full Name</label>
            <input value={profile.name} onChange={(e) => setProfile({ ...profile, name: e.target.value })} className="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2" />
          </div>
          <div>
            <label className="block text-xs font-semibold text-slate-700">Email</label>
            <input type="email" value={profile.email} onChange={(e) => setProfile({ ...profile, email: e.target.value })} className="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2" />
          </div>
        </div>
        <label className="flex items-center justify-between rounded-xl border border-slate-200 bg-slate-50 p-3.5 cursor-pointer">
          <div>
            <p className="font-semibold text-slate-900 text-xs">Two-Factor Authentication (OTP)</p>
            <p className="text-[11px] text-slate-500">Require 6-digit email OTP on new device logins</p>
          </div>
          <input type="checkbox" checked={profile.twoFactor} onChange={(e) => setProfile({ ...profile, twoFactor: e.target.checked })} />
        </label>
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 border-t border-slate-100 pt-4">
          <div>
            <label className="block text-xs font-semibold text-slate-700">New Password</label>
            <input type="password" value={profile.newPassword} onChange={(e) => setProfile({ ...profile, newPassword: e.target.value })} placeholder="Leave blank to keep current" className="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2" />
          </div>
          <div>
            <label className="block text-xs font-semibold text-slate-700">Confirm New Password</label>
            <input type="password" value={profile.confirmPassword} onChange={(e) => setProfile({ ...profile, confirmPassword: e.target.value })} placeholder="Re-enter new password" className="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2" />
          </div>
        </div>
        <button type="submit" className="inline-flex items-center gap-1.5 rounded-xl bg-blue-600 px-5 py-2.5 text-xs font-semibold text-white hover:bg-blue-700">
          <KeyRound className="h-4 w-4" /> Save Profile &amp; Security
        </button>
      </form>
    </div>
  );
};
