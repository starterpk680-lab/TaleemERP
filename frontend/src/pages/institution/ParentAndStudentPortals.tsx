import React, { useState } from 'react';
import { INITIAL_STUDENTS } from './institutionMockData';
import { useToast } from '../../context/ToastContext';

const PARENT_TABS = [
  '1. Dashboard',
  '2. My Children',
  '3. Attendance',
  '4. Fees',
  '5. Invoices',
  '6. Payment History',
  '7. Exam Schedule',
  '8. Results',
  '9. Homework',
  '10. Timetable',
  '11. Notices',
  '12. Messages',
  '13. Notifications',
  '14. Profile',
];

const STUDENT_TABS = [
  '1. Dashboard',
  '2. My Profile',
  '3. My Classes',
  '4. Attendance',
  '5. Timetable',
  '6. Homework',
  '7. Assignments',
  '8. Examinations',
  '9. Results',
  '10. Study Materials',
  '11. Notices',
  '12. Notifications',
  '13. Profile',
];

export const ParentPortalPage: React.FC = () => {
  const [activeTab, setActiveTab] = useState(0);
  const children = INITIAL_STUDENTS.filter((s) => s.father_phone === '0300-1234567');
  const [selectedChildId, setSelectedChildId] = useState(children[0]?.id ?? 1);
  const child = children.find((c) => c.id === selectedChildId) ?? children[0];

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <div>
          <span className="rounded-full bg-violet-100 px-2.5 py-0.5 text-xs font-semibold text-violet-700">Parent Portal (Scoped to Linked Children)</span>
          <h1 className="mt-1 font-display text-2xl font-bold text-slate-900">Welcome, {child.father_name}</h1>
        </div>
        <select
          value={selectedChildId}
          onChange={(e) => setSelectedChildId(Number(e.target.value))}
          className="rounded-xl border border-slate-300 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-800"
        >
          {children.map((c) => (
            <option key={c.id} value={c.id}>Child: {c.full_name} ({c.placement})</option>
          ))}
        </select>
      </div>

      <div className="flex flex-wrap gap-1.5 rounded-2xl border border-slate-200 bg-white p-2 shadow-sm">
        {PARENT_TABS.map((tab, idx) => (
          <button
            key={tab}
            type="button"
            onClick={() => setActiveTab(idx)}
            className={`rounded-xl px-3 py-1.5 text-xs font-semibold transition ${
              activeTab === idx ? 'bg-violet-600 text-white' : 'text-slate-600 hover:bg-slate-100'
            }`}
          >
            {tab}
          </button>
        ))}
      </div>

      <div className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm text-sm text-slate-700">
        <p className="font-semibold text-slate-900">{PARENT_TABS[activeTab]} — {child.full_name} ({child.admission_no})</p>
        <p className="mt-2 text-slate-600">
          Branch: {child.branch_name} • Class/Batch: {child.placement} • Monthly Fee: PKR {child.monthly_fee_pkr.toLocaleString()}
        </p>
      </div>
    </div>
  );
};

export const StudentPortalPage: React.FC = () => {
  const { showToast } = useToast();
  const [activeTab, setActiveTab] = useState(0);
  const student = INITIAL_STUDENTS[0];

  return (
    <div className="space-y-6">
      <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <span className="rounded-full bg-cyan-100 px-2.5 py-0.5 text-xs font-semibold text-cyan-800">Student Portal (Scoped to Own Records)</span>
        <h1 className="mt-1 font-display text-2xl font-bold text-slate-900">{student.full_name}</h1>
        <p className="text-xs text-slate-500">{student.admission_no} • {student.branch_name} • {student.placement}</p>
      </div>

      <div className="flex flex-wrap gap-1.5 rounded-2xl border border-slate-200 bg-white p-2 shadow-sm">
        {STUDENT_TABS.map((tab, idx) => (
          <button
            key={tab}
            type="button"
            onClick={() => setActiveTab(idx)}
            className={`rounded-xl px-3 py-1.5 text-xs font-semibold transition ${
              activeTab === idx ? 'bg-blue-600 text-white' : 'text-slate-600 hover:bg-slate-100'
            }`}
          >
            {tab}
          </button>
        ))}
      </div>

      <div className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm text-sm text-slate-700 space-y-3">
        <p className="font-semibold text-slate-900">{STUDENT_TABS[activeTab]}</p>
        {activeTab === 5 || activeTab === 6 ? (
          <div className="flex items-center justify-between rounded-xl border border-slate-200 bg-slate-50 p-4">
            <span>Physics — Chapter 3 Numericals (Due: 2026-12-06)</span>
            <button
              type="button"
              onClick={() => showToast('success', 'Homework Submitted', 'Your submission was sent to the teacher.')}
              className="rounded-lg bg-blue-600 px-3 py-1.5 text-xs font-semibold text-white"
            >
              Submit Assignment
            </button>
          </div>
        ) : (
          <p className="text-slate-600">Viewing your own authorized {STUDENT_TABS[activeTab]} records.</p>
        )}
      </div>
    </div>
  );
};
