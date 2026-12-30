export type ToastType = 'success' | 'info' | 'warning' | 'error';

export type FlashToast = { type: ToastType; message: string };

export type AuthUser = {
    id: number;
    name: string;
    email: string | null;
    username: string | null;
    phone: string | null;
    user_type: 'super_admin' | 'staff' | 'teacher' | 'student' | 'parent';
    is_owner: boolean;
    role_label?: string;
    is_super_admin: boolean;
};

export type Tenant = {
    id: number;
    slug: string;
    name: string;
    type: string;
    logo_url: string | null;
    status: string;
    modules?: string[];
    attendance_mode?: 'daily' | 'period' | 'both';
    chat?: boolean;
};

export type BranchOption = { id: number; name: string; code: string; is_main: boolean };

export type SharedProps = {
    app: { name: string; timezone: string; currency: string };
    auth: { user: AuthUser | null; can: string[]; impersonating: boolean };
    theme: { allow_toggle: boolean; default: 'light' | 'dark' | 'system' };
    branding: { on_light: string | null; on_dark: string | null; sidebar_dark: boolean; institution_logo: string | null; preview: boolean };
    flash: { toast: FlashToast | null; credentials?: { name: string; login: string | null; password: string; default?: boolean; phone?: string | null; url: string } | null };
    sidebarOpen: boolean;
    /** Shown inside the TaleemERP app: no sidebar or header. */
    embedded?: boolean;
    notifications?: { unread: number } | null;
    tenant?: Tenant;
    branches?: { active_id: number | null; items: BranchOption[] };
    errors: Record<string, string>;
};

export type ActivityItem = {
    id: number;
    action: string;
    description: string | null;
    subject: string | null;
    user: string | null;
    institution?: string | null;
    created_at: string | null;
};

export type BreadcrumbItem = { title: string; href?: string };
