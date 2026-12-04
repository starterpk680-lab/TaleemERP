import React, { useState } from 'react';
import { Plus, AlertTriangle } from 'lucide-react';
import { useToast } from '../../context/ToastContext';
import { useTenantWorkspace } from './InstitutionLayout';
import { useLiveModuleState } from '../../hooks/useLiveModuleState';

interface Slot {
  id: number;
  day: string;
  period: number;
  time: string;
  class_or_batch: string;
  subject: string;
  teacher: string;
  room: string;
}

const INITIAL_SLOTS: Slot[] = [
  { id: 1, day: 'monday', period: 1, time: '08:00 - 08:45', class_or_batch: 'Class 9 - Section A', subject: 'Physics', teacher: 'Prof. Kamran Siddiqui', room: 'Room 101' },
  { id: 2, day: 'monday', period: 2, time: '08:45 - 09:30', class_or_batch: 'Class 9 - Section A', subject: 'Mathematics', teacher: 'Ms. Hira', room: 'Room 101' },
];

export const TimetableAndHomeworkPage: React.FC = () => {
  const { slug } = useTenantWorkspace();
  const { showToast } = useToast();
  const [tab, setTab] = useState<'timetable' | 'homework'>('timetable');
  const [slots, setSlots] = useLiveModuleState<Slot[]>(`tenant:${slug}`, 'timetable_slots', INITIAL_SLOTS);
  const [newSlot, setNewSlot] = useState({
    day: 'monday',
    period: 1,
    time: '08:00 - 08:45',
    class_or_batch: 'Class 10 - Section A',
    subject: 'Physics',
    teacher: 'Prof. Kamran Siddiqui',
    room: 'Room 102',
  });

  const [homeworks, setHomeworks] = useLiveModuleState(`tenant:${slug}`, 'homeworks', [
    { id: 1, class_or_batch: 'Class 9 - Section A', subject: 'Physics', title: 'Chapter 3 Numericals (Q1–Q10)', due_date: '2026-12-06', submissions: 18 },
  ]);
  const [hwTitle, setHwTitle] = useState('');

  const conflict = slots.find(
    (s) => s.day === newSlot.day && s.period === newSlot.period && s.teacher === newSlot.teacher,
  );

  const handleAddSlot = (e: React.FormEvent) => {
    e.preventDefault();
    if (conflict) {
      showToast('error', 'Teacher Conflict Detected', `${newSlot.teacher} is already in ${conflict.class_or_batch} on ${newSlot.day} Period ${newSlot.period}.`);
      return;
    }
    setSlots((prev) => [...prev, { id: Date.now(), ...newSlot }]);
    showToast('success', 'Slot Added', 'Timetable updated.');
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="font-display text-2xl font-bold text-slate-900">Timetable &amp; Homework</h1>
          <p className="text-sm text-slate-500">Conflict-aware weekly timetable and homework assignments.</p>
        </div>
        <div className="inline-flex rounded-xl border border-slate-200 bg-white p-1">
          <button type="button" onClick={() => setTab('timetable')} className={`rounded-lg px-4 py-1.5 text-xs font-semibold ${tab === 'timetable' ? 'bg-blue-600 text-white' : 'text-slate-600'}`}>
            Weekly Timetable
          </button>
          <button type="button" onClick={() => setTab('homework')} className={`rounded-lg px-4 py-1.5 text-xs font-semibold ${tab === 'homework' ? 'bg-blue-600 text-white' : 'text-slate-600'}`}>
            Homework &amp; Submissions
          </button>
        </div>
      </div>

      {tab === 'timetable' ? (
        <div className="space-y-4">
          <form onSubmit={handleAddSlot} className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm space-y-3">
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-6">
              <select value={newSlot.day} onChange={(e) => setNewSlot({ ...newSlot, day: e.target.value })} className="rounded-xl border border-slate-300 px-3 py-2 text-xs">
                {['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'].map((d) => (
                  <option key={d} value={d}>{d.toUpperCase()}</option>
                ))}
              </select>
              <input type="number" min={1} max={10} value={newSlot.period} onChange={(e) => setNewSlot({ ...newSlot, period: Number(e.target.value) })} className="rounded-xl border border-slate-300 px-3 py-2 text-xs" placeholder="Period #" />
              <input value={newSlot.class_or_batch} onChange={(e) => setNewSlot({ ...newSlot, class_or_batch: e.target.value })} className="rounded-xl border border-slate-300 px-3 py-2 text-xs" placeholder="Class / Batch" />
              <input value={newSlot.subject} onChange={(e) => setNewSlot({ ...newSlot, subject: e.target.value })} className="rounded-xl border border-slate-300 px-3 py-2 text-xs" placeholder="Subject" />
              <input value={newSlot.teacher} onChange={(e) => setNewSlot({ ...newSlot, teacher: e.target.value })} className="rounded-xl border border-slate-300 px-3 py-2 text-xs" placeholder="Teacher" />
              <button type="submit" className="inline-flex items-center justify-center gap-1 rounded-xl bg-blue-600 px-3 py-2 text-xs font-semibold text-white">
                <Plus className="h-3.5 w-3.5" /> Add Slot
              </button>
            </div>
            {conflict && (
              <div className="flex items-center gap-2 rounded-xl bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-800 border border-amber-200">
                <AlertTriangle className="h-4 w-4 text-amber-600" />
                Teacher Conflict: {conflict.teacher} is already scheduled in {conflict.class_or_batch} ({conflict.day} Period {conflict.period}).
              </div>
            )}
          </form>

          <div className="rounded-2xl border border-slate-200 bg-white overflow-hidden shadow-sm">
            <table className="w-full text-left text-sm">
              <thead className="bg-slate-50 text-xs font-semibold uppercase text-slate-500">
                <tr>
                  <th className="px-4 py-3">Day &amp; Period</th>
                  <th className="px-4 py-3">Class / Batch</th>
                  <th className="px-4 py-3">Subject</th>
                  <th className="px-4 py-3">Teacher</th>
                  <th className="px-4 py-3">Room</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {slots.map((s) => (
                  <tr key={s.id}>
                    <td className="px-4 py-3 font-semibold capitalize">{s.day} • P{s.period} ({s.time})</td>
                    <td className="px-4 py-3">{s.class_or_batch}</td>
                    <td className="px-4 py-3">{s.subject}</td>
                    <td className="px-4 py-3">{s.teacher}</td>
                    <td className="px-4 py-3 text-slate-500">{s.room}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      ) : (
        <div className="space-y-4">
          <div className="flex gap-2 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <input value={hwTitle} onChange={(e) => setHwTitle(e.target.value)} placeholder="New homework assignment title..." className="flex-1 rounded-xl border border-slate-300 px-3.5 py-2 text-sm" />
            <button
              type="button"
              onClick={() => {
                if (!hwTitle.trim()) return;
                setHomeworks((prev) => [{ id: Date.now(), class_or_batch: 'Class 9 - Section A', subject: 'Physics', title: hwTitle, due_date: '2026-12-08', submissions: 0 }, ...prev]);
                setHwTitle('');
                showToast('success', 'Homework Assigned', 'Visible in Student & Parent portals.');
              }}
              className="rounded-xl bg-blue-600 px-4 py-2 text-xs font-semibold text-white"
            >
              Assign Homework
            </button>
          </div>
          <div className="space-y-3">
            {homeworks.map((h) => (
              <div key={h.id} className="flex items-center justify-between rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <div>
                  <p className="font-semibold text-slate-900">{h.title}</p>
                  <p className="text-xs text-slate-500">{h.class_or_batch} • {h.subject} • Due: {h.due_date}</p>
                </div>
                <span className="rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-blue-700">{h.submissions} Submissions</span>
              </div>
            ))}
          </div>
        </div>
      )}
    </div>
  );
};
