import React, { useEffect, useMemo, useState } from 'react';
import { CheckCircle2, Save, Printer, Calendar, FileBarChart2, Clock } from 'lucide-react';
import { useTenantWorkspace } from './InstitutionLayout';
import { EmployeeRecord, INITIAL_EMPLOYEES, INITIAL_STUDENTS, StudentRecord } from './institutionMockData';
import { useToast } from '../../context/ToastContext';
import { useLiveModuleState } from '../../hooks/useLiveModuleState';
import { apiClient } from '../../api/client';

type AttStatus = 'present' | 'absent' | 'late' | 'half_day' | 'leave';

const addDays = (isoDate: string, delta: number): string => {
  const d = new Date(`${isoDate}T00:00:00`);
  d.setDate(d.getDate() + delta);
  return d.toISOString().slice(0, 10);
};

const getDatesInRange = (from: string, to: string): string[] => {
  if (!from || !to || from > to) return [];
  const out: string[] = [];
  const cur = new Date(`${from}T00:00:00`);
  const end = new Date(`${to}T00:00:00`);
  let guard = 0;
  while (cur <= end && guard < 366) {
    out.push(cur.toISOString().slice(0, 10));
    cur.setDate(cur.getDate() + 1);
    guard++;
  }
  return out;
};

export const AttendancePage: React.FC = () => {
  const { slug, activeBranchId } = useTenantWorkspace();
  const { showToast } = useToast();
  const today = new Date().toISOString().slice(0, 10);

  const [mode, setMode] = useState<'student' | 'employee' | 'leaves' | 'report'>('student');
  const [date, setDate] = useState(today);
  const [selectedClass, setSelectedClass] = useState<string>('all');

  // Unified MySQL-backed attendance map: { [date]: { ["student-1" | "employee-1"]: AttStatus } }
  const [records, setRecords] = useLiveModuleState<Record<string, Record<string, AttStatus>>>(
    `tenant:${slug}`,
    'attendance_records',
    {},
  );
  const [leaves, setLeaves] = useLiveModuleState(`tenant:${slug}`, 'leaves', [
    { id: 1, name: 'Prof. Kamran Siddiqui', type: 'employee', dates: '2026-12-04 to 2026-12-05', reason: 'Family Event', status: 'pending' },
    { id: 2, name: 'Zainab Fatima', type: 'student', dates: '2026-12-03', reason: 'Medical Checkup', status: 'approved' },
  ]);

  // Live students & employees
  const [students, setStudents] = useState<StudentRecord[]>(() => {
    try {
      const local: StudentRecord[] = JSON.parse(localStorage.getItem(`erp_students_${slug}`) || '[]');
      return local.length ? local : INITIAL_STUDENTS;
    } catch {
      return INITIAL_STUDENTS;
    }
  });
  const [employees, setEmployees] = useState<EmployeeRecord[]>(() => {
    try {
      const local: EmployeeRecord[] = JSON.parse(localStorage.getItem(`erp_employees_${slug}`) || '[]');
      return local.length ? local : INITIAL_EMPLOYEES;
    } catch {
      return INITIAL_EMPLOYEES;
    }
  });
  const [schoolName, setSchoolName] = useState<string>(() => {
    try {
      const insts: any[] = JSON.parse(localStorage.getItem('erp_institutions_state') || '[]');
      const match = insts.find((i) => i.slug === slug);
      if (match?.name) return match.name;
    } catch {
      // ignore
    }
    return slug.replace(/-/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());
  });

  useEffect(() => {
    apiClient
      .get(`/app/${slug}/students`)
      .then((res) => {
        if (Array.isArray(res.data?.data) && res.data.data.length > 0) setStudents(res.data.data);
      })
      .catch(() => {});
    apiClient
      .get(`/app/${slug}/employees`)
      .then((res) => {
        if (Array.isArray(res.data?.data) && res.data.data.length > 0) setEmployees(res.data.data);
      })
      .catch(() => {});
    apiClient
      .get('/super-admin/institutions')
      .then((res) => {
        const insts: any[] = res.data?.data;
        const match = Array.isArray(insts) ? insts.find((i) => i.slug === slug) : null;
        if (match?.name) setSchoolName(match.name);
      })
      .catch(() => {});
  }, [slug]);

  const classOptions = useMemo(() => {
    const set = new Set<string>();
    students.forEach((s) => {
      if (s.placement) set.add(s.placement);
    });
    return Array.from(set);
  }, [students]);

  const handleDateChange = (nextDate: string) => {
    if (nextDate > today) {
      showToast('error', 'Future Date Not Allowed', 'You can only mark attendance for today or previous days.');
      setDate(today);
      return;
    }
    setDate(nextDate);
  };

  const scopedStudents = useMemo(
    () =>
      students.filter((s) => {
        if (activeBranchId !== 'all' && s.branch_id !== activeBranchId) return false;
        if (selectedClass !== 'all' && s.placement !== selectedClass) return false;
        return true;
      }),
    [students, activeBranchId, selectedClass],
  );

  const scopedEmployees = useMemo(
    () => employees.filter((e) => activeBranchId === 'all' || e.branch_id === activeBranchId),
    [employees, activeBranchId],
  );

  const list = mode === 'student' ? scopedStudents : scopedEmployees;

  const getPreviousDayStatus = (key: string): AttStatus | null => {
    const prevDate = addDays(date, -1);
    return records[prevDate]?.[key] ?? null;
  };

  const getContinuousLeaveDays = (key: string): number => {
    let count = 0;
    for (let i = 1; i <= 60; i++) {
      const checkDate = addDays(date, -i);
      const st = records[checkDate]?.[key];
      if (st === 'leave' || st === 'absent') {
        count++;
      } else {
        break;
      }
    }
    return count;
  };

  const setPersonStatus = (key: string, st: AttStatus) => {
    if (date > today) {
      showToast('error', 'Future Date Blocked', 'Cannot mark future attendance.');
      return;
    }
    setRecords((prev) => ({
      ...prev,
      [date]: {
        ...(prev[date] || {}),
        [key]: st,
      },
    }));
  };

  // Report state
  const [reportTarget, setReportTarget] = useState<'all_students' | 'one_student' | 'all_staff' | 'one_staff'>('all_students');
  const [reportPersonId, setReportPersonId] = useState<string>('');
  const [reportClass, setReportClass] = useState<string>('all');
  const [fromDate, setFromDate] = useState<string>(`${today.slice(0, 7)}-01`);
  const [toDate, setToDate] = useState<string>(today);

  const setWholeMonthRange = () => {
    setFromDate(`${today.slice(0, 7)}-01`);
    setToDate(today);
  };

  const reportDates = useMemo(() => getDatesInRange(fromDate, toDate > today ? today : toDate), [fromDate, toDate, today]);

  const reportPeople = useMemo(() => {
    if (reportTarget === 'all_students' || reportTarget === 'one_student') {
      const base = students.filter((s) => {
        if (activeBranchId !== 'all' && s.branch_id !== activeBranchId) return false;
        if (reportClass !== 'all' && s.placement !== reportClass) return false;
        return true;
      });
      if (reportTarget === 'one_student') {
        const chosen = base.find((s) => String(s.id) === reportPersonId) ?? base[0];
        return chosen ? [chosen] : [];
      }
      return base;
    }
    const base = employees.filter((e) => activeBranchId === 'all' || e.branch_id === activeBranchId);
    if (reportTarget === 'one_staff') {
      const chosen = base.find((e) => String(e.id) === reportPersonId) ?? base[0];
      return chosen ? [chosen] : [];
    }
    return base;
  }, [reportTarget, reportPersonId, reportClass, students, employees, activeBranchId]);

  const reportPrefix = reportTarget === 'all_students' || reportTarget === 'one_student' ? 'student' : 'employee';

  const reportSummary = useMemo(() => {
    return reportPeople.map((person) => {
      const key = `${reportPrefix}-${person.id}`;
      let present = 0;
      let absent = 0;
      let late = 0;
      let half_day = 0;
      let leave = 0;
      let marked = 0;
      reportDates.forEach((d) => {
        const st = records[d]?.[key];
        if (!st) return;
        marked++;
        if (st === 'present') present++;
        else if (st === 'absent') absent++;
        else if (st === 'late') late++;
        else if (st === 'half_day') half_day++;
        else if (st === 'leave') leave++;
      });
      const pct = marked > 0 ? Math.round(((present + late + half_day * 0.5) / marked) * 100) : 0;
      return { person, present, absent, late, half_day, leave, marked, pct };
    });
  }, [reportPeople, reportPrefix, reportDates, records]);

  return (
    <div className="space-y-5">
      {/* Header & Mode Tabs (Mobile-Friendly) */}
      <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <div>
          <h1 className="font-display text-xl sm:text-2xl font-bold text-slate-900">Attendance &amp; Leave Management</h1>
          <p className="text-xs sm:text-sm text-slate-500">
            Mark today or previous days (future dates blocked), view continuous leave streaks, and print official reports.
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          {mode !== 'report' && mode !== 'leaves' && (
            <div className="flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-2.5 py-1.5">
              <Calendar className="h-3.5 w-3.5 text-blue-600" />
              <input
                type="date"
                max={today}
                value={date}
                onChange={(e) => handleDateChange(e.target.value)}
                className="text-xs font-semibold text-slate-800 focus:outline-none"
              />
            </div>
          )}
          <div className="flex flex-wrap rounded-xl border border-slate-200 bg-white p-1 gap-1">
            {([
              ['student', 'Student Attendance'],
              ['employee', 'Staff Attendance'],
              ['leaves', 'Leave Requests'],
              ['report', 'Attendance Report'],
            ] as const).map(([m, label]) => (
              <button
                key={m}
                type="button"
                onClick={() => setMode(m)}
                className={`rounded-lg px-2.5 sm:px-3 py-1.5 text-xs font-semibold transition ${
                  mode === m ? 'bg-blue-600 text-white' : 'text-slate-600 hover:bg-slate-50'
                }`}
              >
                {label}
              </button>
            ))}
          </div>
        </div>
      </div>

      {/* Class Filter for Student Attendance */}
      {mode === 'student' && (
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-3.5 shadow-sm">
          <div className="flex flex-wrap items-center gap-2">
            <label className="text-xs font-semibold text-slate-700">Select Class / Batch:</label>
            <select
              value={selectedClass}
              onChange={(e) => setSelectedClass(e.target.value)}
              className="rounded-xl border border-slate-300 bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-800 focus:border-blue-600 focus:outline-none"
            >
              <option value="all">All Classes ({students.length})</option>
              {classOptions.map((cls) => (
                <option key={cls} value={cls}>
                  {cls}
                </option>
              ))}
            </select>
          </div>
          <span className="text-xs text-slate-500">
            Showing <strong>{list.length}</strong> student(s) for <strong>{date}</strong>
          </span>
        </div>
      )}

      {/* Leave Requests View */}
      {mode === 'leaves' && (
        <div className="space-y-3">
          {leaves.map((l) => (
            <div key={l.id} className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
              <div>
                <p className="font-semibold text-slate-900">
                  {l.name} <span className="text-xs font-normal text-slate-500">({l.type})</span>
                </p>
                <p className="text-xs text-slate-600">
                  {l.dates} — {l.reason}
                </p>
              </div>
              <div className="flex items-center gap-2">
                <span
                  className={`rounded-full px-2.5 py-0.5 text-xs font-semibold capitalize ${
                    l.status === 'approved'
                      ? 'bg-emerald-100 text-emerald-700'
                      : l.status === 'rejected'
                      ? 'bg-rose-100 text-rose-700'
                      : 'bg-amber-100 text-amber-700'
                  }`}
                >
                  {l.status}
                </span>
                {l.status === 'pending' && (
                  <>
                    <button
                      type="button"
                      onClick={() => {
                        setLeaves((prev) => prev.map((x) => (x.id === l.id ? { ...x, status: 'approved' } : x)));
                        showToast('success', 'Leave Approved', `${l.name}'s leave approved.`);
                      }}
                      className="rounded-lg bg-emerald-600 px-3 py-1 text-xs font-semibold text-white"
                    >
                      Approve
                    </button>
                    <button
                      type="button"
                      onClick={() => {
                        setLeaves((prev) => prev.map((x) => (x.id === l.id ? { ...x, status: 'rejected' } : x)));
                        showToast('info', 'Leave Rejected', `${l.name}'s leave rejected.`);
                      }}
                      className="rounded-lg bg-rose-50 px-3 py-1 text-xs font-semibold text-rose-700"
                    >
                      Reject
                    </button>
                  </>
                )}
              </div>
            </div>
          ))}
        </div>
      )}

      {/* Attendance Report Form View */}
      {mode === 'report' && (
        <div className="space-y-4">
          {/* Report Filters */}
          <div className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <div>
              <label className="block text-[11px] font-semibold text-slate-600">Report Scope</label>
              <select
                value={reportTarget}
                onChange={(e) => {
                  setReportTarget(e.target.value as any);
                  setReportPersonId('');
                }}
                className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold"
              >
                <option value="all_students">Full Students</option>
                <option value="one_student">Single Student</option>
                <option value="all_staff">Full Staff</option>
                <option value="one_staff">Single Staff</option>
              </select>
            </div>

            {(reportTarget === 'all_students' || reportTarget === 'one_student') && (
              <div>
                <label className="block text-[11px] font-semibold text-slate-600">Class Filter</label>
                <select
                  value={reportClass}
                  onChange={(e) => setReportClass(e.target.value)}
                  className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold"
                >
                  <option value="all">All Classes</option>
                  {classOptions.map((c) => (
                    <option key={c} value={c}>{c}</option>
                  ))}
                </select>
              </div>
            )}

            {(reportTarget === 'one_student' || reportTarget === 'one_staff') && (
              <div>
                <label className="block text-[11px] font-semibold text-slate-600">Select Person</label>
                <select
                  value={reportPersonId}
                  onChange={(e) => setReportPersonId(e.target.value)}
                  className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold"
                >
                  {(reportTarget === 'one_student' ? students : employees).map((p) => (
                    <option key={p.id} value={String(p.id)}>
                      {p.full_name}
                    </option>
                  ))}
                </select>
              </div>
            )}

            <div>
              <label className="block text-[11px] font-semibold text-slate-600">From Date</label>
              <input
                type="date"
                max={today}
                value={fromDate}
                onChange={(e) => setFromDate(e.target.value)}
                className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold"
              />
            </div>

            <div>
              <label className="block text-[11px] font-semibold text-slate-600">To Date</label>
              <input
                type="date"
                max={today}
                value={toDate}
                onChange={(e) => setToDate(e.target.value)}
                className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-semibold"
              />
            </div>

            <div className="flex items-end gap-2">
              <button
                type="button"
                onClick={setWholeMonthRange}
                className="rounded-xl border border-blue-200 bg-blue-50 px-3 py-2 text-xs font-semibold text-blue-700 hover:bg-blue-100"
              >
                Whole Month
              </button>
              <button
                type="button"
                onClick={() => window.print()}
                className="inline-flex items-center gap-1.5 rounded-xl bg-blue-600 px-4 py-2 text-xs font-semibold text-white hover:bg-blue-700"
              >
                <Printer className="h-3.5 w-3.5" /> Print / PDF
              </button>
            </div>
          </div>

          {/* Official Report Form Sheet */}
          <div className="rounded-2xl border border-slate-200 bg-white p-5 sm:p-6 shadow-sm space-y-5">
            {/* Report Header: Title on Left, Registered School Name on Top Right */}
            <div className="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between border-b border-slate-200 pb-4">
              <div>
                <div className="inline-flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-blue-600">
                  <FileBarChart2 className="h-4 w-4" /> Official Attendance Report
                </div>
                <h2 className="mt-1 font-display text-xl font-bold text-slate-900">
                  {reportPrefix === 'student' ? 'Student Attendance Summary' : 'Staff Attendance Summary'}
                </h2>
                <p className="text-xs text-slate-500">
                  Period: <strong>{fromDate}</strong> to <strong>{toDate}</strong> ({reportDates.length} day(s))
                  {reportPrefix === 'student' && reportClass !== 'all' ? ` • Class: ${reportClass}` : ''}
                </p>
              </div>
              <div className="sm:text-right">
                <p className="text-[11px] font-semibold uppercase text-slate-400">Registered Institution</p>
                <p className="font-display text-lg font-bold text-slate-900">{schoolName}</p>
                <p className="text-xs text-slate-500">Generated: {today}</p>
              </div>
            </div>

            <div className="overflow-x-auto">
              <table className="w-full min-w-[600px] text-left text-xs">
                <thead className="bg-slate-50 font-semibold uppercase text-slate-500">
                  <tr>
                    <th className="px-3 py-2.5">Name</th>
                    <th className="px-3 py-2.5">{reportPrefix === 'student' ? 'Class / Batch' : 'Designation'}</th>
                    <th className="px-3 py-2.5 text-center text-emerald-700">Present</th>
                    <th className="px-3 py-2.5 text-center text-rose-700">Absent</th>
                    <th className="px-3 py-2.5 text-center text-amber-700">Late</th>
                    <th className="px-3 py-2.5 text-center text-slate-700">Half Day</th>
                    <th className="px-3 py-2.5 text-center text-violet-700">Leave</th>
                    <th className="px-3 py-2.5 text-right">Attendance %</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {reportSummary.map((row) => (
                    <tr key={row.person.id}>
                      <td className="px-3 py-2.5 font-semibold text-slate-900">{row.person.full_name}</td>
                      <td className="px-3 py-2.5 text-slate-500">
                        {'placement' in row.person ? row.person.placement : row.person.designation}
                      </td>
                      <td className="px-3 py-2.5 text-center font-semibold text-emerald-700">{row.present}</td>
                      <td className="px-3 py-2.5 text-center font-semibold text-rose-700">{row.absent}</td>
                      <td className="px-3 py-2.5 text-center font-semibold text-amber-700">{row.late}</td>
                      <td className="px-3 py-2.5 text-center font-semibold text-slate-700">{row.half_day}</td>
                      <td className="px-3 py-2.5 text-center font-semibold text-violet-700">{row.leave}</td>
                      <td className="px-3 py-2.5 text-right font-bold text-slate-900">{row.pct}%</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      )}

      {/* Daily Attendance Marking (Responsive: Cards on Mobile, Table on Desktop) */}
      {(mode === 'student' || mode === 'employee') && (
        <div className="rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden">
          {/* Desktop Table */}
          <div className="hidden md:block overflow-x-auto">
            <table className="w-full text-left text-sm">
              <thead className="bg-slate-50 text-xs font-semibold uppercase text-slate-500">
                <tr>
                  <th className="px-4 py-3">Name</th>
                  <th className="px-4 py-3">{mode === 'student' ? 'Class / Branch' : 'Designation / Branch'}</th>
                  <th className="px-4 py-3">Previous Day ({addDays(date, -1)})</th>
                  <th className="px-4 py-3">Continuous Leave Streak</th>
                  <th className="px-4 py-3">Mark ({date})</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {list.map((item) => {
                  const key = `${mode}-${item.id}`;
                  const current = records[date]?.[key] ?? 'present';
                  const prevStatus = getPreviousDayStatus(key);
                  const streak = getContinuousLeaveDays(key);
                  return (
                    <tr key={key}>
                      <td className="px-4 py-3 font-semibold text-slate-900">{item.full_name}</td>
                      <td className="px-4 py-3 text-xs text-slate-500">
                        {'placement' in item ? item.placement : item.designation} • {item.branch_name}
                      </td>
                      <td className="px-4 py-3 text-xs">
                        {prevStatus ? (
                          <span className="rounded-full bg-slate-100 px-2.5 py-0.5 font-semibold capitalize text-slate-700">
                            {prevStatus.replace('_', ' ')}
                          </span>
                        ) : (
                          <span className="text-slate-400">Not marked</span>
                        )}
                      </td>
                      <td className="px-4 py-3 text-xs">
                        {streak > 0 ? (
                          <span className="inline-flex items-center gap-1 rounded-full bg-rose-50 px-2.5 py-0.5 font-semibold text-rose-700">
                            <Clock className="h-3 w-3" /> {streak} continuous day(s)
                          </span>
                        ) : (
                          <span className="text-slate-400">0 days</span>
                        )}
                      </td>
                      <td className="px-4 py-3">
                        <div className="flex flex-wrap gap-1.5">
                          {(['present', 'absent', 'late', 'half_day', 'leave'] as AttStatus[]).map((st) => (
                            <button
                              key={st}
                              type="button"
                              onClick={() => setPersonStatus(key, st)}
                              className={`rounded-lg px-2.5 py-1 text-xs font-semibold capitalize transition ${
                                current === st
                                  ? st === 'present'
                                    ? 'bg-emerald-600 text-white'
                                    : st === 'absent'
                                    ? 'bg-rose-600 text-white'
                                    : 'bg-amber-500 text-white'
                                  : 'bg-slate-100 text-slate-600 hover:bg-slate-200'
                              }`}
                            >
                              {st.replace('_', ' ')}
                            </button>
                          ))}
                        </div>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>

          {/* Mobile Friendly Card List */}
          <div className="md:hidden divide-y divide-slate-100">
            {list.map((item) => {
              const key = `${mode}-${item.id}`;
              const current = records[date]?.[key] ?? 'present';
              const prevStatus = getPreviousDayStatus(key);
              const streak = getContinuousLeaveDays(key);
              return (
                <div key={key} className="p-4 space-y-2.5">
                  <div className="flex items-start justify-between gap-2">
                    <div>
                      <p className="font-semibold text-sm text-slate-900">{item.full_name}</p>
                      <p className="text-xs text-slate-500">
                        {'placement' in item ? item.placement : item.designation} • {item.branch_name}
                      </p>
                    </div>
                    {streak > 0 && (
                      <span className="rounded-full bg-rose-50 px-2 py-0.5 text-[11px] font-semibold text-rose-700">
                        {streak}d streak
                      </span>
                    )}
                  </div>
                  <p className="text-[11px] text-slate-500">
                    Prev day ({addDays(date, -1)}):{' '}
                    <strong className="capitalize text-slate-700">{prevStatus ? prevStatus.replace('_', ' ') : 'Not marked'}</strong>
                  </p>
                  <div className="grid grid-cols-5 gap-1.5">
                    {(['present', 'absent', 'late', 'half_day', 'leave'] as AttStatus[]).map((st) => (
                      <button
                        key={st}
                        type="button"
                        onClick={() => setPersonStatus(key, st)}
                        className={`rounded-lg py-1.5 text-[11px] font-semibold capitalize transition ${
                          current === st
                            ? st === 'present'
                              ? 'bg-emerald-600 text-white'
                              : st === 'absent'
                              ? 'bg-rose-600 text-white'
                              : 'bg-amber-500 text-white'
                            : 'bg-slate-100 text-slate-600'
                        }`}
                      >
                        {st === 'half_day' ? 'Half' : st}
                      </button>
                    ))}
                  </div>
                </div>
              );
            })}
          </div>

          <div className="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 p-4">
            <span className="inline-flex items-center gap-1.5 text-xs text-slate-500">
              <CheckCircle2 className="h-4 w-4 text-emerald-500" /> {list.length} record(s) for {date}
            </span>
            <button
              type="button"
              onClick={() => {
                // Persist default 'present' for any unmarked rows on this date
                setRecords((prev) => {
                  const dayMap = { ...(prev[date] || {}) };
                  list.forEach((item) => {
                    const key = `${mode}-${item.id}`;
                    if (!dayMap[key]) dayMap[key] = 'present';
                  });
                  return { ...prev, [date]: dayMap };
                });
                showToast('success', 'Attendance Saved', `Saved ${mode} attendance for ${date} to database.`);
              }}
              className="inline-flex items-center gap-1.5 rounded-xl bg-blue-600 px-5 py-2 text-xs font-semibold text-white hover:bg-blue-700"
            >
              <Save className="h-4 w-4" /> Save Attendance
            </button>
          </div>
        </div>
      )}
    </div>
  );
};
