export interface BranchItem {
  id: number;
  name: string;
  code: string;
  phone: string;
  address: string;
  is_main: boolean;
  status: 'active' | 'inactive';
}

export interface CustomFieldItem {
  id: number;
  step_name: string;
  field_key: string;
  label: string;
  field_type: 'text' | 'number' | 'date' | 'dropdown' | 'checkbox' | 'radio' | 'textarea' | 'file';
  options_json?: string[];
  is_required: boolean;
  is_enabled: boolean;
  sort_order: number;
}

export interface StudentRecord {
  id: number;
  branch_id: number;
  branch_name: string;
  admission_no: string;
  full_name: string;
  gender: 'male' | 'female' | 'other';
  dob: string;
  phone: string;
  city: string;
  father_name: string;
  father_phone: string;
  placement: string;
  admission_status: 'pending' | 'approved' | 'rejected' | 'enrolled' | 'transferred' | 'withdrawn';
  monthly_fee_pkr: number;
  initial_total_pkr: number;
  admission_date: string;
  email?: string;
  details?: Record<string, any>;
}

export const INITIAL_BRANCHES: BranchItem[] = [
  { id: 1, name: 'Main Campus', code: 'MAIN', phone: '042-35761234', address: 'Gulberg III, Lahore', is_main: true, status: 'active' },
  { id: 2, name: 'Johar Town Campus', code: 'JT-02', phone: '042-35178900', address: 'Block G, Johar Town, Lahore', is_main: false, status: 'active' },
];

export const INITIAL_CUSTOM_FIELDS: CustomFieldItem[] = [
  { id: 1, step_name: 'personal', field_key: 'hifz_status', label: 'Hifz / Nazra Status', field_type: 'dropdown', options_json: ['None', 'Nazra', 'Hafiz'], is_required: false, is_enabled: true, sort_order: 1 },
  { id: 2, step_name: 'contact', field_key: 'pickup_person', label: 'Authorized Pickup Person', field_type: 'text', is_required: true, is_enabled: true, sort_order: 2 },
];

export const INITIAL_STUDENTS: StudentRecord[] = [
  {
    id: 1,
    branch_id: 1,
    branch_name: 'Main Campus',
    admission_no: 'ADM-2026-1001',
    full_name: 'Zainab Fatima',
    gender: 'female',
    dob: '2012-04-15',
    phone: '0300-1234567',
    city: 'Lahore',
    father_name: 'Muhammad Tariq',
    father_phone: '0300-1234567',
    placement: 'Class 9 - Section A',
    admission_status: 'enrolled',
    monthly_fee_pkr: 4500,
    initial_total_pkr: 9500,
    admission_date: '2026-09-01',
  },
  {
    id: 2,
    branch_id: 1,
    branch_name: 'Main Campus',
    admission_no: 'ADM-2026-1002',
    full_name: 'Hamza Tariq',
    gender: 'male',
    dob: '2014-08-22',
    phone: '0300-1234567',
    city: 'Lahore',
    father_name: 'Muhammad Tariq',
    father_phone: '0300-1234567',
    placement: 'Class 7 - Section B',
    admission_status: 'enrolled',
    monthly_fee_pkr: 3800,
    initial_total_pkr: 3800,
    admission_date: '2026-09-01',
  },
  {
    id: 3,
    branch_id: 2,
    branch_name: 'Johar Town Campus',
    admission_no: 'ADM-2026-2001',
    full_name: 'Bilal Ahmed',
    gender: 'male',
    dob: '2009-11-03',
    phone: '0321-7654321',
    city: 'Lahore',
    father_name: 'Ahmed Raza',
    father_phone: '0321-7654321',
    placement: 'MDCAT Evening Batch',
    admission_status: 'pending',
    monthly_fee_pkr: 6500,
    initial_total_pkr: 11500,
    admission_date: '2026-12-01',
  },
];

export interface EmployeeRecord {
  id: number;
  branch_id: number;
  branch_name: string;
  employee_code: string;
  full_name: string;
  category: 'teaching' | 'administrative' | 'accounting' | 'reception' | 'security' | 'support' | 'other';
  designation: string;
  phone: string;
  employment_type: 'permanent' | 'contract' | 'part_time' | 'hourly';
  lifecycle_status: 'joining' | 'probation' | 'confirmation' | 'resignation' | 'termination' | 'rejoining';
  joining_date: string;
  basic_salary_pkr: number;
  gross_salary_pkr: number;
  net_salary_pkr: number;
  details?: Record<string, any>;
}

export const INITIAL_EMPLOYEES: EmployeeRecord[] = [
  {
    id: 1,
    branch_id: 1,
    branch_name: 'Main Campus',
    employee_code: 'EMP-1001',
    full_name: 'Prof. Kamran Siddiqui',
    category: 'teaching',
    designation: 'Senior Physics Lecturer',
    phone: '0300-5551122',
    employment_type: 'permanent',
    lifecycle_status: 'confirmation',
    joining_date: '2024-03-01',
    basic_salary_pkr: 55000,
    gross_salary_pkr: 65000,
    net_salary_pkr: 62500,
  },
  {
    id: 2,
    branch_id: 2,
    branch_name: 'Johar Town Campus',
    employee_code: 'EMP-2001',
    full_name: 'Sanaullah Khan',
    category: 'accounting',
    designation: 'Branch Accountant',
    phone: '0321-4449988',
    employment_type: 'permanent',
    lifecycle_status: 'probation',
    joining_date: '2026-10-15',
    basic_salary_pkr: 40000,
    gross_salary_pkr: 45000,
    net_salary_pkr: 44000,
  },
];
