import React, { useState } from 'react';
import { Book, Package, Bus, Award, Megaphone, Printer, Plus } from 'lucide-react';
import { AnimatedModal } from '../../components/ui/MotionPrimitives';
import { INITIAL_STUDENTS } from './institutionMockData';
import { useToast } from '../../context/ToastContext';
import { useTenantWorkspace } from './InstitutionLayout';
import { useLiveModuleState } from '../../hooks/useLiveModuleState';

export const ExtendedOperationsPage: React.FC = () => {
  const { slug } = useTenantWorkspace();
  const { showToast } = useToast();
  const [tab, setTab] = useState<'library' | 'inventory' | 'transport' | 'certificates' | 'notices'>('library');

  const [books, setBooks] = useLiveModuleState(`tenant:${slug}`, 'library_books', [
    { id: 1, title: 'FSC Physics Part 1', author: 'Punjab Textbook Board', total: 30, available: 24 },
    { id: 2, title: 'Oxford Progressive English 9', author: 'Oxford', total: 20, available: 18 },
  ]);
  const [bookTitle, setBookTitle] = useState('');

  const [inventory] = useState([
    { id: 1, name: 'Whiteboard Markers (Box)', category: 'Stationery', qty: 3, threshold: 5 },
    { id: 2, name: 'A4 Printing Paper (Ream)', category: 'Printing', qty: 24, threshold: 10 },
  ]);

  const [routes] = useState([
    { id: 1, route: 'Gulberg III -> Johar Town', vehicle: 'LEA-2026', driver: 'Aslam Khan (0300-1122334)', fee: 2500 },
  ]);

  const [certModal, setCertModal] = useState<string | null>(null);
  const [notices, setNotices] = useLiveModuleState(`tenant:${slug}`, 'notices', [
    { id: 1, title: 'Winter Timing Update', body: 'School timings will be 8:30 AM to 1:30 PM starting Monday.', audience: 'all' },
  ]);
  const [noticeTitle, setNoticeTitle] = useState('');

  return (
    <div className="space-y-6">
      <div>
        <h1 className="font-display text-2xl font-bold text-slate-900">Campus Operations &amp; Communication</h1>
        <p className="text-sm text-slate-500">Library, Inventory, Transport, Printable Certificates, and Notices.</p>
      </div>

      <div className="flex flex-wrap gap-1.5 rounded-2xl border border-slate-200 bg-white p-1.5 shadow-sm">
        {([
          ['library', 'Library', Book],
          ['inventory', 'Inventory', Package],
          ['transport', 'Transport', Bus],
          ['certificates', 'Certificates', Award],
          ['notices', 'Notices', Megaphone],
        ] as const).map(([key, label, Icon]) => (
          <button
            key={key}
            type="button"
            onClick={() => setTab(key)}
            className={`inline-flex items-center gap-1.5 rounded-xl px-3.5 py-2 text-xs font-semibold transition ${
              tab === key ? 'bg-blue-600 text-white' : 'text-slate-600 hover:bg-slate-100'
            }`}
          >
            <Icon className="h-3.5 w-3.5" /> {label}
          </button>
        ))}
      </div>

      {tab === 'library' && (
        <div className="space-y-4">
          <div className="flex gap-2 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <input value={bookTitle} onChange={(e) => setBookTitle(e.target.value)} placeholder="Add new book title..." className="flex-1 rounded-xl border border-slate-300 px-3 py-2 text-sm" />
            <button
              type="button"
              onClick={() => {
                if (!bookTitle.trim()) return;
                setBooks((b) => [{ id: Date.now(), title: bookTitle, author: 'Campus Library', total: 10, available: 10 }, ...b]);
                setBookTitle('');
                showToast('success', 'Book Added', 'Library catalog updated.');
              }}
              className="inline-flex items-center gap-1 rounded-xl bg-blue-600 px-4 py-2 text-xs font-semibold text-white"
            >
              <Plus className="h-4 w-4" /> Add Book
            </button>
          </div>
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
            {books.map((b) => (
              <div key={b.id} className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <p className="font-semibold text-slate-900">{b.title}</p>
                <p className="text-xs text-slate-500">{b.author} • Available: {b.available} / {b.total}</p>
              </div>
            ))}
          </div>
        </div>
      )}

      {tab === 'inventory' && (
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
          {inventory.map((i) => (
            <div key={i.id} className="flex items-center justify-between rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
              <div>
                <p className="font-semibold text-slate-900">{i.name}</p>
                <p className="text-xs text-slate-500">{i.category}</p>
              </div>
              <span className={`rounded-full px-3 py-1 text-xs font-semibold ${i.qty <= i.threshold ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-700'}`}>
                Qty: {i.qty} {i.qty <= i.threshold && '(Low Stock)'}
              </span>
            </div>
          ))}
        </div>
      )}

      {tab === 'transport' && (
        <div className="space-y-3">
          {routes.map((r) => (
            <div key={r.id} className="flex flex-wrap items-center justify-between rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
              <div>
                <p className="font-semibold text-slate-900">{r.route} ({r.vehicle})</p>
                <p className="text-xs text-slate-500">Driver: {r.driver}</p>
              </div>
              <span className="font-bold text-blue-700 text-sm">PKR {r.fee.toLocaleString()}/mo</span>
            </div>
          ))}
        </div>
      )}

      {tab === 'certificates' && (
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
          {['Character Certificate', 'School Leaving Certificate', 'Merit Certificate'].map((type) => (
            <div key={type} className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm space-y-3">
              <h3 className="font-display text-base font-bold text-slate-900">{type}</h3>
              <p className="text-xs text-slate-500">Generate &amp; print official PDF certificate for {INITIAL_STUDENTS[0].full_name}.</p>
              <button
                type="button"
                onClick={() => setCertModal(type)}
                className="inline-flex items-center gap-1.5 rounded-xl bg-blue-600 px-4 py-2 text-xs font-semibold text-white"
              >
                <Printer className="h-3.5 w-3.5" /> Issue &amp; Print
              </button>
            </div>
          ))}
        </div>
      )}

      {tab === 'notices' && (
        <div className="space-y-4">
          <div className="flex gap-2 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <input value={noticeTitle} onChange={(e) => setNoticeTitle(e.target.value)} placeholder="Notice headline..." className="flex-1 rounded-xl border border-slate-300 px-3 py-2 text-sm" />
            <button
              type="button"
              onClick={() => {
                if (!noticeTitle.trim()) return;
                setNotices((n) => [{ id: Date.now(), title: noticeTitle, body: 'Published to Staff, Parents & Students via In-App & Email.', audience: 'all' }, ...n]);
                setNoticeTitle('');
                showToast('success', 'Notice Published', 'Sent to all portal users.');
              }}
              className="rounded-xl bg-blue-600 px-4 py-2 text-xs font-semibold text-white"
            >
              Publish Notice
            </button>
          </div>
          {notices.map((n) => (
            <div key={n.id} className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
              <p className="font-semibold text-slate-900">{n.title}</p>
              <p className="text-xs text-slate-600 mt-1">{n.body}</p>
            </div>
          ))}
        </div>
      )}

      <AnimatedModal open={!!certModal} onClose={() => setCertModal(null)} title={certModal ?? 'Certificate'}>
        <div className="space-y-4 text-sm">
          <div className="rounded-xl border-2 border-slate-800 bg-slate-50 p-6 text-center space-y-2">
            <p className="text-xs uppercase tracking-widest text-slate-500">Official Certificate</p>
            <h3 className="font-display text-xl font-bold text-slate-900">{certModal}</h3>
            <p className="text-xs text-slate-700">
              This is to certify that <strong>{INITIAL_STUDENTS[0].full_name}</strong> ({INITIAL_STUDENTS[0].admission_no}) is a bonafide student of {INITIAL_STUDENTS[0].placement}.
            </p>
          </div>
          <button type="button" onClick={() => window.print()} className="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-slate-900 py-2.5 font-semibold text-white">
            <Printer className="h-4 w-4" /> Print Certificate PDF
          </button>
        </div>
      </AnimatedModal>
    </div>
  );
};
