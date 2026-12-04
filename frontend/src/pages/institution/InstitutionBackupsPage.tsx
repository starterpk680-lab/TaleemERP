import React, { useEffect, useState } from 'react';
import { Database, Download, Upload, RotateCcw, Trash2 } from 'lucide-react';
import { useTenantWorkspace } from './InstitutionLayout';
import { useToast } from '../../context/ToastContext';
import { apiClient } from '../../api/client';

export const InstitutionBackupsPage: React.FC = () => {
  const { slug } = useTenantWorkspace();
  const { showToast } = useToast();
  const [busy, setBusy] = useState(false);

  const [backups, setBackups] = useState<any[]>(() => {
    try {
      const all = JSON.parse(localStorage.getItem('erp_tenant_backups') || '[]');
      return all.filter((b: any) => b.institution_slug === slug);
    } catch {
      return [];
    }
  });

  const refreshBackups = () => {
    apiClient
      .get('/super-admin/backups')
      .then((res) => {
        if (Array.isArray(res.data?.data)) {
          setBackups(res.data.data.filter((b: any) => b.institution_slug === slug));
        }
      })
      .catch(() => {});
  };

  useEffect(() => {
    refreshBackups();
  }, [slug]);

  const downloadJson = (snapshot: any) => {
    const blob = new Blob([JSON.stringify(snapshot, null, 2)], { type: 'application/json' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `taleemerp-backup-${slug}-${new Date().toISOString().slice(0, 10)}.json`;
    a.click();
    URL.revokeObjectURL(url);
  };

  const handleExport = async () => {
    setBusy(true);
    try {
      const res = await apiClient.get(`/app/${slug}/backup/export`).catch(() => null);
      const localPayments = JSON.parse(localStorage.getItem('erp_submitted_payments') || '[]').filter(
        (p: any) => !p.institution_slug || p.institution_slug === slug,
      );
      const localStudents = JSON.parse(localStorage.getItem(`erp_students_${slug}`) || '[]');
      const snapshot = res?.data?.data ?? {
        version: '1.0',
        exported_at: new Date().toISOString(),
        institution_slug: slug,
        subscription_payments: localPayments,
        students: localStudents,
      };
      if (!snapshot.students?.length && localStudents.length) {
        snapshot.students = localStudents;
      }
      downloadJson(snapshot);
      const localRow = {
        id: Date.now(),
        institution_slug: slug,
        institution_name: slug.replace(/-/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase()),
        backup_type: 'admin_export',
        snapshot_json: JSON.stringify(snapshot),
        created_at: new Date().toISOString(),
      };
      const all = JSON.parse(localStorage.getItem('erp_tenant_backups') || '[]');
      localStorage.setItem('erp_tenant_backups', JSON.stringify([localRow, ...all]));
      setBackups((prev) => [localRow, ...prev]);
      showToast('success', 'Backup Downloaded', `Full JSON backup downloaded for /app/${slug}.`);
    } finally {
      setBusy(false);
    }
  };

  const handleImportFile = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;
    setBusy(true);
    try {
      const parsed = JSON.parse(await file.text());
      await apiClient.post(`/app/${slug}/backup/import`, { snapshot: parsed }).catch(() => {});
      if (Array.isArray(parsed.subscription_payments)) {
        const existing = JSON.parse(localStorage.getItem('erp_submitted_payments') || '[]');
        const merged = [...parsed.subscription_payments, ...existing.filter((x: any) => x.institution_slug !== slug)];
        localStorage.setItem('erp_submitted_payments', JSON.stringify(merged));
      }
      if (Array.isArray(parsed.students)) {
        localStorage.setItem(`erp_students_${slug}`, JSON.stringify(parsed.students));
      }
      showToast('success', 'Backup Imported', `Restored records from ${file.name}.`);
    } catch {
      showToast('error', 'Invalid File', 'Please select a valid TaleemERP .json backup file.');
    } finally {
      setBusy(false);
      e.target.value = '';
    }
  };

  const handleRestoreSnapshot = async (b: any) => {
    const snapshot = typeof b.snapshot_json === 'string' ? JSON.parse(b.snapshot_json) : b.snapshot_json;
    await apiClient.post(`/app/${slug}/backup/import`, { snapshot }).catch(() => {});
    if (Array.isArray(snapshot?.subscription_payments)) {
      const existing = JSON.parse(localStorage.getItem('erp_submitted_payments') || '[]');
      const merged = [...snapshot.subscription_payments, ...existing.filter((x: any) => x.institution_slug !== slug)];
      localStorage.setItem('erp_submitted_payments', JSON.stringify(merged));
    }
    showToast('success', 'Workspace Restored', 'Your saved backup has been restored.');
  };

  const handleClearMyData = async (withBackup: boolean) => {
    await apiClient
      .delete(`/super-admin/institutions/${slug}/data`, { data: { create_backup: withBackup } })
      .catch(() => {});
    if (withBackup) {
      await handleExport();
    }
    const remaining = JSON.parse(localStorage.getItem('erp_submitted_payments') || '[]').filter(
      (p: any) => p.institution_slug !== slug,
    );
    localStorage.setItem('erp_submitted_payments', JSON.stringify(remaining));
    localStorage.removeItem(`erp_students_${slug}`);
    showToast(
      withBackup ? 'success' : 'info',
      withBackup ? 'Backed Up & Data Cleared' : 'Workspace Data Deleted',
      withBackup ? 'Your backup was saved/downloaded and active records cleared.' : 'Active records cleared.',
    );
  };

  return (
    <div className="space-y-6">
      <div>
        <h1 className="font-display text-2xl font-bold text-slate-900">Data &amp; Backups</h1>
        <p className="text-sm text-slate-500">
          Download your institution&apos;s backup anytime, import/restore a previous backup if you return, or clear your workspace data.
        </p>
      </div>

      <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
        <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm space-y-3">
          <div className="flex items-center gap-2 text-blue-600 font-bold text-sm">
            <Download className="h-4 w-4" /> Export / Download Backup
          </div>
          <p className="text-xs text-slate-500">Save a complete JSON backup of your institution&apos;s records to your device and cloud archive.</p>
          <button
            type="button"
            disabled={busy}
            onClick={handleExport}
            className="w-full rounded-xl bg-blue-600 py-2.5 text-xs font-semibold text-white hover:bg-blue-700 disabled:opacity-60"
          >
            Download Backup (.json)
          </button>
        </div>

        <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm space-y-3">
          <div className="flex items-center gap-2 text-emerald-600 font-bold text-sm">
            <Upload className="h-4 w-4" /> Import / Restore Backup
          </div>
          <p className="text-xs text-slate-500">Upload a previously downloaded `.json` backup file to restore your records.</p>
          <label className="flex w-full cursor-pointer items-center justify-center rounded-xl border border-emerald-200 bg-emerald-50 py-2.5 text-xs font-semibold text-emerald-700 hover:bg-emerald-100">
            Choose Backup File (.json)
            <input type="file" accept=".json,application/json" onChange={handleImportFile} className="hidden" />
          </label>
        </div>

        <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm space-y-3">
          <div className="flex items-center gap-2 text-rose-600 font-bold text-sm">
            <Trash2 className="h-4 w-4" /> Clear / Delete Data
          </div>
          <p className="text-xs text-slate-500">Remove your active workspace records (with automatic backup download or permanently).</p>
          <div className="flex gap-2">
            <button
              type="button"
              onClick={() => handleClearMyData(true)}
              className="flex-1 rounded-xl bg-amber-500 py-2 text-xs font-semibold text-white hover:bg-amber-600"
            >
              Backup &amp; Clear
            </button>
            <button
              type="button"
              onClick={() => handleClearMyData(false)}
              className="flex-1 rounded-xl bg-rose-600 py-2 text-xs font-semibold text-white hover:bg-rose-700"
            >
              Delete All
            </button>
          </div>
        </div>
      </div>

      <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm space-y-3">
        <div className="flex items-center gap-2 font-display text-base font-bold text-slate-900">
          <Database className="h-4 w-4 text-blue-600" /> Saved Backup History ({backups.length})
        </div>
        {backups.length === 0 ? (
          <p className="text-xs text-slate-400">No saved snapshots yet. Click &ldquo;Download Backup (.json)&rdquo; above to create one.</p>
        ) : (
          <div className="space-y-2">
            {backups.map((b) => (
              <div key={b.id} className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-xs">
                <div>
                  <p className="font-semibold text-slate-900">{b.institution_name} — {String(b.backup_type || 'export').replace('_', ' ')}</p>
                  <p className="text-slate-500">Saved: {String(b.created_at || '').slice(0, 10)}</p>
                </div>
                <div className="flex gap-2">
                  <button
                    type="button"
                    onClick={() => downloadJson(typeof b.snapshot_json === 'string' ? JSON.parse(b.snapshot_json) : b.snapshot_json)}
                    className="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1 font-semibold text-slate-700 hover:bg-slate-100"
                  >
                    <Download className="h-3.5 w-3.5" /> Download
                  </button>
                  <button
                    type="button"
                    onClick={() => handleRestoreSnapshot(b)}
                    className="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-2.5 py-1 font-semibold text-white hover:bg-emerald-700"
                  >
                    <RotateCcw className="h-3.5 w-3.5" /> Restore
                  </button>
                </div>
              </div>
            ))}
          </div>
        )}
      </div>
    </div>
  );
};
