import React, { useEffect, useState } from 'react';
import { Database, Download, RotateCcw, Trash2, Search } from 'lucide-react';
import { apiClient } from '../../api/client';
import { useToast } from '../../context/ToastContext';
import { MOCK_INSTITUTIONS } from './superAdminMockData';

export const SuperAdminBackupsPage: React.FC = () => {
  const { showToast } = useToast();
  const [search, setSearch] = useState('');

  const [institutions, setInstitutions] = useState<typeof MOCK_INSTITUTIONS>(() => {
    try {
      const saved = JSON.parse(localStorage.getItem('erp_institutions_state') || '[]');
      return Array.isArray(saved) && saved.length > 0 ? saved : MOCK_INSTITUTIONS;
    } catch {
      return MOCK_INSTITUTIONS;
    }
  });

  const [backups, setBackups] = useState<any[]>(() => {
    try {
      return JSON.parse(localStorage.getItem('erp_tenant_backups') || '[]');
    } catch {
      return [];
    }
  });

  const refreshData = () => {
    apiClient
      .get('/super-admin/institutions')
      .then((res) => {
        if (Array.isArray(res.data?.data) && res.data.data.length > 0) {
          setInstitutions(res.data.data);
        }
      })
      .catch(() => {});

    apiClient
      .get('/super-admin/backups')
      .then((res) => {
        if (Array.isArray(res.data?.data)) {
          setBackups(res.data.data);
          localStorage.setItem('erp_tenant_backups', JSON.stringify(res.data.data));
        }
      })
      .catch(() => {});
  };

  useEffect(() => {
    refreshData();
  }, []);

  const downloadJson = (slug: string, snapshot: any) => {
    const blob = new Blob([JSON.stringify(snapshot, null, 2)], { type: 'application/json' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `taleemerp-backup-${slug}-${new Date().toISOString().slice(0, 10)}.json`;
    a.click();
    URL.revokeObjectURL(url);
  };

  const handleBackup = async (inst: typeof MOCK_INSTITUTIONS[number]) => {
    const res = await apiClient.post(`/super-admin/institutions/${inst.slug}/backup`).catch(() => null);
    const snapshot = res?.data?.snapshot ?? {
      version: '1.0',
      exported_at: new Date().toISOString(),
      institution_slug: inst.slug,
      institution: inst,
      subscription_payments: JSON.parse(localStorage.getItem('erp_submitted_payments') || '[]').filter(
        (p: any) => p.institution_slug === inst.slug,
      ),
    };
    const row = res?.data?.data ?? {
      id: Date.now(),
      institution_slug: inst.slug,
      institution_name: inst.name,
      backup_type: 'manual',
      snapshot_json: JSON.stringify(snapshot),
      created_at: new Date().toISOString(),
    };
    const next = [row, ...backups];
    setBackups(next);
    localStorage.setItem('erp_tenant_backups', JSON.stringify(next));
    downloadJson(inst.slug, snapshot);
    showToast('success', 'Backup Saved & Downloaded', `Backup created for ${inst.name}.`);
  };

  const handleDeleteUserData = async (inst: typeof MOCK_INSTITUTIONS[number], createBackup: boolean) => {
    await apiClient
      .delete(`/super-admin/institutions/${inst.slug}/data`, { data: { create_backup: createBackup } })
      .catch(() => {});

    if (createBackup) {
      const snapshot = {
        version: '1.0',
        exported_at: new Date().toISOString(),
        institution_slug: inst.slug,
        institution: inst,
        subscription_payments: JSON.parse(localStorage.getItem('erp_submitted_payments') || '[]').filter(
          (p: any) => p.institution_slug === inst.slug,
        ),
      };
      const row = {
        id: Date.now(),
        institution_slug: inst.slug,
        institution_name: inst.name,
        backup_type: 'pre_delete',
        snapshot_json: JSON.stringify(snapshot),
        created_at: new Date().toISOString(),
      };
      const nextBackups = [row, ...backups];
      setBackups(nextBackups);
      localStorage.setItem('erp_tenant_backups', JSON.stringify(nextBackups));
      refreshData();
    }

    const remainingInsts = institutions.filter((i) => i.slug !== inst.slug);
    setInstitutions(remainingInsts);
    localStorage.setItem('erp_institutions_state', JSON.stringify(remainingInsts));

    const remainingPayments = JSON.parse(localStorage.getItem('erp_submitted_payments') || '[]').filter(
      (p: any) => p.institution_slug !== inst.slug,
    );
    localStorage.setItem('erp_submitted_payments', JSON.stringify(remainingPayments));

    showToast(
      createBackup ? 'success' : 'info',
      createBackup ? 'Backed Up & Data Deleted' : 'User Data Deleted',
      createBackup
        ? `${inst.name} archived in Saved Backups and removed from active database.`
        : `${inst.name} permanently deleted without backup.`,
    );
  };

  const handleRestore = async (b: any) => {
    const snapshot = typeof b.snapshot_json === 'string' ? JSON.parse(b.snapshot_json) : b.snapshot_json;
    await apiClient
      .post(`/super-admin/institutions/${b.institution_slug}/restore`, { backup_id: b.id, snapshot })
      .catch(() => {});

    if (snapshot?.institution) {
      const exists = institutions.some((i) => i.slug === b.institution_slug);
      if (!exists) {
        const nextInsts = [snapshot.institution, ...institutions];
        setInstitutions(nextInsts);
        localStorage.setItem('erp_institutions_state', JSON.stringify(nextInsts));
      }
    }
    showToast('success', 'User Data Restored', `${b.institution_name} restored to active database.`);
    refreshData();
  };

  const handleDeleteArchive = async (id: number) => {
    await apiClient.delete(`/super-admin/backups/${id}`).catch(() => {});
    const next = backups.filter((b) => b.id !== id);
    setBackups(next);
    localStorage.setItem('erp_tenant_backups', JSON.stringify(next));
    showToast('info', 'Backup Removed', 'Archived backup deleted.');
  };

  const q = search.trim().toLowerCase();
  const filteredInsts = q
    ? institutions.filter((i) => i.name.toLowerCase().includes(q) || i.slug.toLowerCase().includes(q))
    : institutions;

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="font-display text-2xl font-bold text-slate-900">Data &amp; Backups Manager</h1>
          <p className="text-sm text-slate-500">
            Back up any institution&apos;s data, delete inactive user data (with or without backup), and restore returning users anytime.
          </p>
        </div>
        <div className="relative w-full sm:w-72">
          <Search className="absolute left-3 top-2.5 h-4 w-4 text-slate-400" />
          <input
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Search institution or slug..."
            className="w-full rounded-xl border border-slate-200 bg-white py-2 pl-9 pr-3 text-xs focus:border-blue-600 focus:outline-none"
          />
        </div>
      </div>

      {/* Active Institutions */}
      <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm space-y-3">
        <h2 className="font-display text-base font-bold text-slate-900">
          Active Institutions / Users ({filteredInsts.length})
        </h2>
        <div className="space-y-2.5">
          {filteredInsts.map((inst) => (
            <div
              key={inst.slug}
              className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-xs"
            >
              <div>
                <p className="font-bold text-slate-900">
                  {inst.name} <span className="font-normal text-slate-500">(/app/{inst.slug})</span>
                </p>
                <p className="text-slate-500">
                  Owner: {inst.owner_name} • Status: <span className="font-semibold capitalize">{inst.subscription_status}</span>
                </p>
              </div>
              <div className="flex flex-wrap items-center gap-2">
                <button
                  type="button"
                  onClick={() => handleBackup(inst)}
                  className="inline-flex items-center gap-1.5 rounded-lg border border-blue-200 bg-blue-50 px-3 py-1.5 font-semibold text-blue-700 hover:bg-blue-100"
                >
                  <Download className="h-3.5 w-3.5" /> Backup &amp; Download
                </button>
                <button
                  type="button"
                  onClick={() => handleDeleteUserData(inst, true)}
                  className="inline-flex items-center gap-1.5 rounded-lg bg-amber-500 px-3 py-1.5 font-semibold text-white hover:bg-amber-600"
                >
                  <Database className="h-3.5 w-3.5" /> Backup &amp; Delete Data
                </button>
                <button
                  type="button"
                  onClick={() => handleDeleteUserData(inst, false)}
                  className="inline-flex items-center gap-1.5 rounded-lg bg-rose-600 px-3 py-1.5 font-semibold text-white hover:bg-rose-700"
                >
                  <Trash2 className="h-3.5 w-3.5" /> Delete Permanently
                </button>
              </div>
            </div>
          ))}
        </div>
      </div>

      {/* Saved Backups */}
      <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm space-y-3">
        <h2 className="font-display text-base font-bold text-slate-900">
          Saved Backups ({backups.length}) — Restore Returning Users
        </h2>
        {backups.length === 0 ? (
          <p className="text-xs text-slate-400">No backups saved yet. Use &ldquo;Backup &amp; Download&rdquo; or &ldquo;Backup &amp; Delete Data&rdquo; above.</p>
        ) : (
          <div className="space-y-2.5">
            {backups.map((b) => (
              <div
                key={b.id}
                className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-xs"
              >
                <div>
                  <p className="font-bold text-slate-900">
                    {b.institution_name} <span className="font-normal text-slate-500">(/app/{b.institution_slug})</span>
                  </p>
                  <p className="text-slate-500">
                    Type: <span className="font-semibold capitalize">{String(b.backup_type || 'manual').replace('_', ' ')}</span> • Saved:{' '}
                    {String(b.created_at || '').slice(0, 10)}
                  </p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                  <button
                    type="button"
                    onClick={() => {
                      const snap = typeof b.snapshot_json === 'string' ? JSON.parse(b.snapshot_json) : b.snapshot_json;
                      downloadJson(b.institution_slug, snap);
                    }}
                    className="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-3 py-1.5 font-semibold text-slate-700 hover:bg-slate-100"
                  >
                    <Download className="h-3.5 w-3.5" /> Download JSON
                  </button>
                  <button
                    type="button"
                    onClick={() => handleRestore(b)}
                    className="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-3 py-1.5 font-semibold text-white hover:bg-emerald-700"
                  >
                    <RotateCcw className="h-3.5 w-3.5" /> Restore Data
                  </button>
                  <button
                    type="button"
                    onClick={() => handleDeleteArchive(b.id)}
                    className="inline-flex items-center gap-1 rounded-lg bg-rose-50 px-3 py-1.5 font-semibold text-rose-700 hover:bg-rose-100"
                  >
                    <Trash2 className="h-3.5 w-3.5" /> Delete Backup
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
