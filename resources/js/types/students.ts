export type ClassOption = { id: number; name: string; level?: number | null; sections: { id: number; name: string; capacity?: number | null }[] };
export type FeeHeadOption = { id: number; name: string; code: string; frequency: string };
export type FamilyGuardian = { id: number; name: string; relation: 'father' | 'mother' | 'guardian'; relation_detail: string | null; phone: string | null; cnic: string | null; occupation: string | null; address: string | null; has_login: boolean };
export type FamilyChild = { id: number; name: string; admission_no: string; status: string; class: string | null };
export type Family = { guardian_ids: number[]; guardians: FamilyGuardian[]; children: FamilyChild[]; address?: string | null; city?: string | null };
export type Usage = { used: number; limit: number | null };

export const STUDENT_STATUSES: Record<string, string> = { active: 'Active', inactive: 'Inactive', withdrawn: 'Withdrawn', transferred: 'Transferred', graduated: 'Graduated' };
export const GENDERS: Record<string, string> = { male: 'Male', female: 'Female', other: 'Other' };
export const BLOOD_GROUPS = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];
export const RELIGIONS = ['Islam', 'Christianity', 'Hinduism', 'Sikhism', 'Other'];
export const fmtCnic = (c: string | null | undefined) => (c && c.length === 13 ? `${c.slice(0, 5)}-${c.slice(5, 12)}-${c.slice(12)}` : (c ?? ''));
export const relationLabel = (g: { relation: string; relation_detail?: string | null }) => (g.relation === 'guardian' ? (g.relation_detail || 'Guardian') : g.relation === 'father' ? 'Father' : 'Mother');
