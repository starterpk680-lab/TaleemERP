import React, { useState } from 'react';
import { Plus, Power, ArrowUp, ArrowDown } from 'lucide-react';
import { useTenantWorkspace } from './InstitutionLayout';
import { useToast } from '../../context/ToastContext';
import { CustomFieldItem, INITIAL_CUSTOM_FIELDS } from './institutionMockData';
import { useLiveModuleState } from '../../hooks/useLiveModuleState';

export const BranchesPage: React.FC = () => {
  const { branches, setBranches } = useTenantWorkspace();
  const { showToast } = useToast();
  const [name, setName] = useState('');
  const [city, setCity] = useState('');

  const handleAdd = (e: React.FormEvent) => {
    e.preventDefault();
    if (!name.trim()) return;
    setBranches((prev) => [
      ...prev,
      { id: Date.now(), name, code: `BR-${prev.length + 1}`, phone: '042-0000000', address: city || 'Campus Address', is_main: false, status: 'active' },
    ]);
    setName('');
    setCity('');
    showToast('success', 'Branch Created', 'New campus added to your institution.');
  };

  return (
    <div className="space-y-6">
      <div>
        <h1 className="font-display text-2xl font-bold text-slate-900">Branches &amp; Campuses</h1>
        <p className="text-sm text-slate-500">Manage multiple campuses under one institution with isolated branch reporting.</p>
      </div>

      <form onSubmit={handleAdd} className="flex flex-wrap gap-2 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
        <input
          required
          value={name}
          onChange={(e) => setName(e.target.value)}
          placeholder="Branch / Campus Name"
          className="flex-1 min-w-[200px] rounded-xl border border-slate-300 px-3.5 py-2 text-sm"
        />
        <input
          value={city}
          onChange={(e) => setCity(e.target.value)}
          placeholder="Address / Area"
          className="flex-1 min-w-[180px] rounded-xl border border-slate-300 px-3.5 py-2 text-sm"
        />
        <button type="submit" className="inline-flex items-center gap-1.5 rounded-xl bg-blue-600 px-4 py-2 text-sm font-semibold text-white">
          <Plus className="h-4 w-4" /> Add Branch
        </button>
      </form>

      <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
        {branches.map((b) => (
          <div key={b.id} className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm flex items-start justify-between">
            <div>
              <div className="flex items-center gap-2">
                <h3 className="font-display text-lg font-bold text-slate-900">{b.name}</h3>
                {b.is_main && <span className="rounded-full bg-blue-100 px-2 py-0.5 text-[11px] font-semibold text-blue-700">Main Campus</span>}
              </div>
              <p className="text-xs text-slate-500 mt-1">{b.code} • {b.address}</p>
              <span className={`mt-3 inline-block rounded-full px-2.5 py-0.5 text-xs font-semibold ${b.status === 'active' ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600'}`}>
                {b.status}
              </span>
            </div>
            {!b.is_main && (
              <button
                type="button"
                onClick={() => {
                  setBranches((prev) =>
                    prev.map((item) => (item.id === b.id ? { ...item, status: item.status === 'active' ? 'inactive' : 'active' } : item)),
                  );
                  showToast('info', 'Branch Updated', `${b.name} status toggled.`);
                }}
                className="inline-flex items-center gap-1 rounded-xl border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
              >
                <Power className="h-3.5 w-3.5" /> {b.status === 'active' ? 'Deactivate' : 'Activate'}
              </button>
            )}
          </div>
        ))}
      </div>
    </div>
  );
};

export const AcademicsPage: React.FC = () => {
  const { academicModel, setAcademicModel } = useTenantWorkspace();
  const { showToast } = useToast();
  const [classes, setClasses] = useState([
    { id: 1, name: 'Class 9', sections: ['Section A', 'Section B'] },
    { id: 2, name: 'Class 10', sections: ['Section A'] },
  ]);
  const [courses, setCourses] = useState([
    { id: 1, name: 'MDCAT Preparation', batches: ['Morning Batch (8 AM)', 'Evening Batch (4 PM)'] },
    { id: 2, name: 'FSC Pre-Medical', batches: ['Evening Batch (5 PM)'] },
  ]);
  const [newClass, setNewClass] = useState('');
  const [newCourse, setNewCourse] = useState('');

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="font-display text-2xl font-bold text-slate-900">Dual Academic Structure</h1>
          <p className="text-sm text-slate-500">Configure School (Classes &amp; Sections), Academy (Courses &amp; Batches), or Both.</p>
        </div>
        <div className="inline-flex rounded-xl border border-slate-200 bg-white p-1">
          {(['school', 'academy', 'both'] as const).map((m) => (
            <button
              key={m}
              type="button"
              onClick={() => {
                setAcademicModel(m);
                showToast('success', 'Academic Model Updated', `Active mode: ${m.toUpperCase()}`);
              }}
              className={`rounded-lg px-3 py-1.5 text-xs font-semibold capitalize ${
                academicModel === m ? 'bg-blue-600 text-white' : 'text-slate-600'
              }`}
            >
              {m}
            </button>
          ))}
        </div>
      </div>

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
        {(academicModel === 'school' || academicModel === 'both') && (
          <div className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm space-y-4">
            <h2 className="font-display text-lg font-bold text-slate-900">School Structure (Classes &amp; Sections)</h2>
            <div className="flex gap-2">
              <input
                value={newClass}
                onChange={(e) => setNewClass(e.target.value)}
                placeholder="New class name (e.g. Class 8)"
                className="flex-1 rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
              <button
                type="button"
                onClick={() => {
                  if (!newClass.trim()) return;
                  setClasses((c) => [...c, { id: Date.now(), name: newClass, sections: ['Section A'] }]);
                  setNewClass('');
                  showToast('success', 'Class Added', 'School class & default Section A created.');
                }}
                className="rounded-xl bg-blue-600 px-4 py-2 text-xs font-semibold text-white"
              >
                Add Class
              </button>
            </div>
            <div className="space-y-2">
              {classes.map((c) => (
                <div key={c.id} className="rounded-xl border border-slate-200 bg-slate-50 p-3 text-sm">
                  <p className="font-semibold text-slate-900">{c.name}</p>
                  <p className="text-xs text-slate-500">Sections: {c.sections.join(', ')}</p>
                </div>
              ))}
            </div>
          </div>
        )}

        {(academicModel === 'academy' || academicModel === 'both') && (
          <div className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm space-y-4">
            <h2 className="font-display text-lg font-bold text-slate-900">Academy Structure (Courses &amp; Batches)</h2>
            <div className="flex gap-2">
              <input
                value={newCourse}
                onChange={(e) => setNewCourse(e.target.value)}
                placeholder="New course (e.g. ECAT Entry Test)"
                className="flex-1 rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
              <button
                type="button"
                onClick={() => {
                  if (!newCourse.trim()) return;
                  setCourses((c) => [...c, { id: Date.now(), name: newCourse, batches: ['Evening Batch'] }]);
                  setNewCourse('');
                  showToast('success', 'Course Added', 'Academy course & batch created.');
                }}
                className="rounded-xl bg-violet-600 px-4 py-2 text-xs font-semibold text-white"
              >
                Add Course
              </button>
            </div>
            <div className="space-y-2">
              {courses.map((c) => (
                <div key={c.id} className="rounded-xl border border-slate-200 bg-slate-50 p-3 text-sm">
                  <p className="font-semibold text-slate-900">{c.name}</p>
                  <p className="text-xs text-slate-500">Batches: {c.batches.join(', ')}</p>
                </div>
              ))}
            </div>
          </div>
        )}
      </div>
    </div>
  );
};

export const CustomFieldsPage: React.FC = () => {
  const { slug } = useTenantWorkspace();
  const { showToast } = useToast();
  const [fields, setFields] = useLiveModuleState<CustomFieldItem[]>(`tenant:${slug}`, 'custom_fields', INITIAL_CUSTOM_FIELDS);
  const [label, setLabel] = useState('');
  const [fieldType, setFieldType] = useState<CustomFieldItem['field_type']>('text');
  const [isRequired, setIsRequired] = useState(false);

  const addField = (e: React.FormEvent) => {
    e.preventDefault();
    if (!label.trim()) return;
    setFields((prev) => [
      ...prev,
      {
        id: Date.now(),
        step_name: 'personal',
        field_key: label.toLowerCase().replace(/\s+/g, '_'),
        label,
        field_type: fieldType,
        options_json: fieldType === 'dropdown' || fieldType === 'radio' ? ['Option 1', 'Option 2'] : undefined,
        is_required: isRequired,
        is_enabled: true,
        sort_order: prev.length + 1,
      },
    ]);
    setLabel('');
    showToast('success', 'Custom Field Added', 'Field will appear in Student Registration & Profile.');
  };

  const move = (idx: number, dir: -1 | 1) => {
    const target = idx + dir;
    if (target < 0 || target >= fields.length) return;
    const next = [...fields];
    [next[idx], next[target]] = [next[target], next[idx]];
    setFields(next.map((f, i) => ({ ...f, sort_order: i + 1 })));
  };

  return (
    <div className="space-y-6 max-w-4xl">
      <div>
        <h1 className="font-display text-2xl font-bold text-slate-900">Custom Fields Builder</h1>
        <p className="text-sm text-slate-500">Add configurable fields to Student Registration, set required/optional rules, and reorder.</p>
      </div>

      <form onSubmit={addField} className="grid grid-cols-1 gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-4">
        <input
          required
          value={label}
          onChange={(e) => setLabel(e.target.value)}
          placeholder="Field Label (e.g. Transport Route)"
          className="rounded-xl border border-slate-300 px-3 py-2 text-sm sm:col-span-2"
        />
        <select
          value={fieldType}
          onChange={(e) => setFieldType(e.target.value as CustomFieldItem['field_type'])}
          className="rounded-xl border border-slate-300 px-3 py-2 text-sm"
        >
          <option value="text">Text</option>
          <option value="number">Number</option>
          <option value="date">Date</option>
          <option value="dropdown">Dropdown</option>
          <option value="checkbox">Checkbox</option>
          <option value="radio">Radio</option>
          <option value="textarea">Textarea</option>
          <option value="file">File Upload</option>
        </select>
        <div className="flex items-center justify-between gap-2">
          <label className="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-700">
            <input type="checkbox" checked={isRequired} onChange={(e) => setIsRequired(e.target.checked)} />
            Required
          </label>
          <button type="submit" className="rounded-xl bg-blue-600 px-4 py-2 text-xs font-semibold text-white">
            Add Field
          </button>
        </div>
      </form>

      <div className="space-y-2">
        {fields.map((f, idx) => (
          <div key={f.id} className="flex items-center justify-between rounded-xl border border-slate-200 bg-white px-4 py-3 shadow-sm">
            <div>
              <p className="text-sm font-semibold text-slate-900">
                {f.label} {f.is_required && <span className="text-rose-500">*</span>}
              </p>
              <p className="text-xs text-slate-500">Type: {f.field_type} • Key: {f.field_key}</p>
            </div>
            <div className="flex items-center gap-2">
              <button type="button" onClick={() => move(idx, -1)} className="rounded border p-1 text-slate-500 hover:text-blue-600">
                <ArrowUp className="h-3.5 w-3.5" />
              </button>
              <button type="button" onClick={() => move(idx, 1)} className="rounded border p-1 text-slate-500 hover:text-blue-600">
                <ArrowDown className="h-3.5 w-3.5" />
              </button>
              <button
                type="button"
                onClick={() =>
                  setFields((prev) => prev.map((x) => (x.id === f.id ? { ...x, is_enabled: !x.is_enabled } : x)))
                }
                className={`rounded-lg px-2.5 py-1 text-xs font-semibold ${
                  f.is_enabled ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-500'
                }`}
              >
                {f.is_enabled ? 'Enabled' : 'Disabled'}
              </button>
            </div>
          </div>
        ))}
      </div>
    </div>
  );
};
