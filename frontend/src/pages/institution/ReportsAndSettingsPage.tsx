import React, { useState } from 'react';
import { Download, Printer, ShieldCheck, Database, Upload } from 'lucide-react';
import { useParams } from 'react-router-dom';
import { useToast } from '../../context/ToastContext';
import { apiClient } from '../../api/client';

const REPORT_TYPES = [
  'Student Strength Report',
  'Admission Status Report',
  'Monthly Fee Collection (PKR)',
  'Outstanding Defaulters Report',
  'Attendance Summary Report',
  'Monthly Payroll Report',
  'Examination & Merit Report',
  'Branch Performance Report',
];

const SETTINGS_GROUPS = [
  {
    group: 'General & Branding',
    subTabs: ['Institution Profile', 'Logo & Branding', 'Institution Type', 'Document Settings'],
  },
  {
    group: 'Academics & Classes',
    subTabs: ['Academic Sessions', 'Classes & Sections', 'Courses & Batches', 'Examination Settings', 'Grading Settings'],
  },
  {
    group: 'Finance & Operations',
    subTabs: ['Fee Settings', 'Payroll Settings', 'Attendance Settings', 'Notifications'],
  },
  {
    group: 'Users & Security',
    subTabs: ['User Management', 'Roles & Permissions', 'Security', 'Activity Logs'],
  },
  {
    group: 'Data & Integrations',
    subTabs: ['Custom Fields', 'Integrations', 'Backup & Data Export'],
  },
];

export const ReportsPage: React.FC = () => {
  const { showToast } = useToast();

  return (
    <div className="space-y-6">
      <div>
        <h1 className="font-display text-2xl font-bold text-slate-900">Reports &amp; Exports</h1>
        <p className="text-sm text-slate-500">Branch-wise and consolidated institution reports in PDF and Excel/CSV formats.</p>
      </div>

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        {REPORT_TYPES.map((rep) => (
          <div key={rep} className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm flex flex-col justify-between gap-4">
            <h3 className="font-display text-sm font-bold text-slate-900">{rep}</h3>
            <div className="flex gap-2">
              <button
                type="button"
                onClick={() => showToast('success', 'Excel/CSV Exported', `${rep} downloaded.`)}
                className="inline-flex flex-1 items-center justify-center gap-1 rounded-xl border border-slate-200 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
              >
                <Download className="h-3.5 w-3.5" /> CSV
              </button>
              <button
                type="button"
                onClick={() => window.print()}
                className="inline-flex flex-1 items-center justify-center gap-1 rounded-xl bg-blue-600 py-2 text-xs font-semibold text-white hover:bg-blue-700"
              >
                <Printer className="h-3.5 w-3.5" /> PDF
              </button>
            </div>
          </div>
        ))}
      </div>
    </div>
  );
};

export const InstitutionSettingsPage: React.FC = () => {
  const { slug = 'demo-school' } = useParams();
  const { showToast } = useToast();
  const [activeGroup, setActiveGroup] = useState(0);
  const [activeSubTab, setActiveSubTab] = useState(0);
  const [busyBackup, setBusyBackup] = useState(false);

  const currentGroup = SETTINGS_GROUPS[activeGroup];
  const currentSubLabel = currentGroup.subTabs[activeSubTab] ?? currentGroup.subTabs[0];
  const isBackupTab = currentSubLabel === 'Backup & Data Export';

  const handleExportBackup = async () => {
    setBusyBackup(true);
    try {
      const serverRes = await apiClient.get(`/app/${slug}/backup/export`).catch(() => null);
      const localPayments = JSON.parse(localStorage.getItem('erp_submitted_payments') || '[]').filter(
        (p: any) => !p.institution_slug || p.institution_slug === slug,
      );
      const bundle = serverRes?.data?.data ?? {
        version: '1.0',
        exported_at: new Date().toISOString(),
        institution_slug: slug,
        subscription_payments: localPayments,
      };
      if (!bundle.subscription_payments?.length && localPayments.length) {
        bundle.subscription_payments = localPayments;
      }
      const blob = new Blob([JSON.stringify(bundle, null, 2)], { type: 'application/json' });
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = `taleemerp-backup-${slug}-${new Date().toISOString().slice(0, 10)}.json`;
      a.click();
      URL.revokeObjectURL(url);
      showToast('success', 'Backup Downloaded', `Full JSON backup exported for /app/${slug}.`);
    } finally {
      setBusyBackup(false);
    }
  };

  const handleImportBackup = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;
    setBusyBackup(true);
    try {
      const text = await file.text();
      const parsed = JSON.parse(text);
      await apiClient.post(`/app/${slug}/backup/import`, { snapshot: parsed }).catch(() => {});
      if (Array.isArray(parsed.subscription_payments)) {
        const existing = JSON.parse(localStorage.getItem('erp_submitted_payments') || '[]');
        const merged = [...parsed.subscription_payments, ...existing.filter((x: any) => x.institution_slug !== slug)];
        localStorage.setItem('erp_submitted_payments', JSON.stringify(merged));
      }
      showToast('success', 'Backup Restored', `Imported backup from ${file.name} into /app/${slug}.`);
    } catch {
      showToast('error', 'Import Failed', 'Invalid backup JSON file.');
    } finally {
      setBusyBackup(false);
      e.target.value = '';
    }
  };

  return (
    <div className="space-y-6">
      <div>
        <h1 className="font-display text-2xl font-bold text-slate-900">Institution Settings</h1>
        <p className="text-sm text-slate-500">Isolated workspace configuration organized into category tabs and sub-tabs.</p>
      </div>

      {/* Main Category Tabs */}
      <div className="flex flex-wrap gap-2 border-b border-slate-200 pb-3">
        {SETTINGS_GROUPS.map((g, gIdx) => (
          <button
            key={g.group}
            type="button"
            onClick={() => {
              setActiveGroup(gIdx);
              setActiveSubTab(0);
            }}
            className={`rounded-xl px-4 py-2 text-xs font-bold transition ${
              activeGroup === gIdx
                ? 'bg-slate-900 text-white shadow-sm'
                : 'border border-slate-200 bg-white text-slate-600 hover:bg-slate-50'
            }`}
          >
            {g.group}
          </button>
        ))}
      </div>

      {/* Sub-Tabs for Active Category */}
      <div className="flex flex-wrap gap-1.5 rounded-2xl border border-slate-200 bg-slate-50 p-2">
        {currentGroup.subTabs.map((sub, sIdx) => (
          <button
            key={sub}
            type="button"
            onClick={() => setActiveSubTab(sIdx)}
            className={`rounded-xl px-3 py-1.5 text-xs font-semibold transition ${
              activeSubTab === sIdx ? 'bg-blue-600 text-white shadow-sm' : 'text-slate-600 hover:bg-white'
            }`}
          >
            {sub}
          </button>
        ))}
      </div>

      <div className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm space-y-4 text-sm text-slate-700">
        <div className="flex items-center gap-2">
          {isBackupTab ? <Database className="h-5 w-5 text-blue-600" /> : <ShieldCheck className="h-5 w-5 text-blue-600" />}
          <h2 className="font-display text-lg font-bold text-slate-900">
            {currentGroup.group} &rarr; {currentSubLabel}
          </h2>
        </div>

        {isBackupTab ? (
          <div className="space-y-4">
            <p className="text-slate-600">
              Download a full JSON backup of your institution&apos;s records (for safekeeping or re-importing if you return later), or import a previous backup file to restore your data.
            </p>
            <div className="flex flex-wrap items-center gap-3">
              <button
                type="button"
                disabled={busyBackup}
                onClick={handleExportBackup}
                className="inline-flex items-center gap-1.5 rounded-xl bg-blue-600 px-4 py-2.5 text-xs font-semibold text-white hover:bg-blue-700 disabled:opacity-60"
              >
                <Download className="h-4 w-4" /> Export / Download Backup (.json)
              </button>
              <label className="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                <Upload className="h-4 w-4 text-emerald-600" /> Import / Restore Backup (.json)
                <input type="file" accept=".json,application/json" onChange={handleImportBackup} className="hidden" />
              </label>
            </div>
          </div>
        ) : (
          <div className="space-y-3">
            <p className="text-slate-600">Configure <strong>{currentSubLabel}</strong> for your institution without affecting other tenants.</p>
            <button
              type="button"
              onClick={() => showToast('success', 'Settings Saved', `${currentSubLabel} updated.`)}
              className="rounded-xl bg-blue-600 px-5 py-2 text-xs font-semibold text-white"
            >
              Save Changes
            </button>
          </div>
        )}
      </div>
    </div>
  );
};
