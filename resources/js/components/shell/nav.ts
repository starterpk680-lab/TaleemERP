import { Activity, ArchiveRestore, ArrowUpCircle, Award, Banknote, BarChart3, BookCopy, BookMarked, BookOpen, BookOpenCheck, Boxes, Building2, Calculator, CalendarDays, CalendarHeart, CalendarOff, CalendarRange, ClipboardCheck, ClipboardList, Clock, Coins, CreditCard, FilePlus2, FileQuestion, FileSpreadsheet, FileText, Globe, GraduationCap, HandCoins, House, IdCard, Inbox, KeyRound, Landmark, Layers, LayoutDashboard, Library, Mail, Megaphone, Menu, MessageSquareQuote, MessageSquareText, MessagesSquare, NotebookPen, NotebookText, Paintbrush, Palette, PieChart, Receipt, ReceiptText, School, Send, Settings, Settings2, ShieldAlert, ShieldCheck, Timer, UserCheck, UserCog, UserPlus, Users, Wallet, type LucideIcon } from 'lucide-react';
import { adminUrl, tenantUrl } from '@/lib/urls';

export type NavItem = {
    title: string;
    href: string;
    icon: LucideIcon;
    /** Any of these permissions shows the item (UI only — server re-checks). */
    can?: string[];
    /** Match nested URLs as active. */
    prefix?: boolean;
    /** Only shown when the institution has this module. */
    module?: string;
    /** Only shown when the school takes period-wise attendance (Settings → Attendance). */
    periodMode?: boolean;
    /** Only shown when the school has parent–teacher chat switched on (Settings → Chat). */
    chat?: boolean;
    /** Portal: parents only (not students). */
    parentOnly?: boolean;
};

export type NavGroup = { label: string; items: NavItem[] };

/** Navigation grows module by module as each phase ships. */
export function adminNav(): NavGroup[] {
    return [
        {
            label: 'Platform',
            items: [
                { title: 'Dashboard', href: adminUrl(), icon: LayoutDashboard },
                { title: 'Applications', href: adminUrl('applications'), icon: ClipboardList, prefix: true, can: ['platform.applications.manage'] },
                { title: 'Institutions', href: adminUrl('institutions'), icon: Building2, prefix: true, can: ['platform.institutions.manage'] },
                { title: 'School backups', href: adminUrl('school-backups'), icon: ArchiveRestore, can: ['platform.institutions.delete'] },
            ],
        },
        {
            label: 'Billing',
            items: [
                { title: 'Payments', href: adminUrl('payments'), icon: Wallet, prefix: true, can: ['platform.payments.manage'] },
                { title: 'Quotations', href: adminUrl('quotations'), icon: FileText, prefix: true, can: ['platform.quotations.manage'] },
                { title: 'Marketing', href: adminUrl('marketing'), icon: Megaphone, prefix: true, can: ['platform.marketing.manage'] },
                { title: 'Question bank', href: adminUrl('question-bank'), icon: Library, prefix: true, can: ['platform.question_bank.manage'] },
                { title: 'Plans', href: adminUrl('plans'), icon: Layers, can: ['platform.plans.manage'] },
            ],
        },
        {
            label: 'Website',
            items: [
                { title: 'Pages', href: adminUrl('website/pages'), icon: Globe, prefix: true, can: ['platform.cms.manage'] },
                { title: 'FAQs', href: adminUrl('website/faqs'), icon: MessagesSquare, can: ['platform.cms.manage'] },
                { title: 'Testimonials', href: adminUrl('website/testimonials'), icon: MessageSquareQuote, can: ['platform.cms.manage'] },
                { title: 'Menus', href: adminUrl('website/menus'), icon: Menu, can: ['platform.cms.manage'] },
                { title: 'Inbox', href: adminUrl('website/messages'), icon: Inbox, can: ['platform.cms.manage'] },
            ],
        },
        {
            label: 'System',
            items: [
                { title: 'Appearance', href: adminUrl('appearance'), icon: Paintbrush, can: ['platform.appearance.edit'] },
                { title: 'Settings', href: adminUrl('settings'), icon: Settings, can: ['platform.settings.edit'] },
                { title: 'Emails', href: adminUrl('emails'), icon: Mail, can: ['platform.settings.edit'] },
                { title: 'Security', href: adminUrl('security'), icon: ShieldAlert, can: ['platform.settings.edit'] },
                { title: 'System status', href: adminUrl('system'), icon: Activity, can: ['platform.settings.edit'] },
                { title: 'UI kit', href: adminUrl('ui-kit'), icon: Palette },
                { title: 'My account', href: '/account', icon: UserCog },
            ],
        },
    ];
}

export function tenantNav(slug: string): NavGroup[] {
    const t = (path: string) => tenantUrl(slug, path);
    return [
        { label: 'Overview', items: [{ title: 'Dashboard', href: t('dashboard'), icon: LayoutDashboard, can: ['dashboard.view'] }, { title: 'Reports', href: t('reports'), icon: BarChart3, prefix: true, can: ['reports.view', 'students.view', 'attendance.reports', 'staff_attendance.view', 'fees.reports', 'accounts.reports', 'results.calculate', 'report_cards.print', 'payroll.view', 'leave.approve', 'messages.send', 'messages.bulk', 'library.view', 'inventory.view'] }] },
        {
            label: 'Academics',
            items: [
                { title: 'Sessions', href: t('academics/sessions'), icon: CalendarRange, can: ['sessions.view'] },
                { title: 'Classes & sections', href: t('academics/classes'), icon: School, can: ['classes.view'] },
                { title: 'Subjects', href: t('academics/subjects'), icon: BookOpen, can: ['subjects.view'] },
                { title: 'Class subjects', href: t('academics/class-subjects'), icon: BookCopy, can: ['subjects.view'] },
                { title: 'Periods', href: t('academics/periods'), icon: Clock, can: ['timetable.view'] },
                { title: 'Timetable', href: t('academics/timetable'), icon: CalendarDays, can: ['timetable.view'] },
            ],
        },
        {
            label: 'Students',
            items: [
                { title: 'All students', href: t('students'), icon: GraduationCap, can: ['students.view'], prefix: true },
                { title: 'New admission', href: t('students/create'), icon: UserPlus, can: ['students.create'] },
                { title: 'Promotion', href: t('students/promotion'), icon: ArrowUpCircle, can: ['students.promote'] },
                { title: 'Import students', href: t('students/import'), icon: FileSpreadsheet, can: ['students.import'] },
                { title: 'Parent & student logins', href: t('students/logins'), icon: KeyRound, can: ['users.create'], module: 'portal' },
            ],
        },
        {
            label: 'Fees & accounts',
            items: [
                { title: 'Collect fee', href: t('fees/collect'), icon: HandCoins, can: ['fees.collect'], module: 'fees' },
                { title: 'Invoices', href: t('fees/invoices'), icon: FileText, can: ['fees.view'], module: 'fees', prefix: true },
                { title: 'Generate fees', href: t('fees/generate'), icon: FilePlus2, can: ['fees.generate'], module: 'fees' },
                { title: 'Receipts', href: t('fees/payments'), icon: ReceiptText, can: ['fees.view', 'fees.collect'], module: 'fees' },
                { title: 'Fee structure', href: t('fees/structure'), icon: Receipt, can: ['fees.view', 'fees.structure.edit'], module: 'fees' },
                { title: 'Expenses', href: t('accounts/expenses'), icon: Wallet, can: ['expenses.view'], module: 'fees' },
                { title: 'Other income', href: t('accounts/income'), icon: Landmark, can: ['income.view'], module: 'fees' },
                { title: 'Cashbook', href: t('accounts/cashbook'), icon: BookOpenCheck, can: ['cashbook.view'], module: 'fees' },
                { title: 'Finance reports', href: t('accounts/reports'), icon: PieChart, can: ['fees.reports', 'accounts.reports'], module: 'fees' },
            ],
        },
        {
            label: 'Attendance',
            items: [
                { title: 'Student attendance', href: t('attendance'), icon: ClipboardCheck, can: ['attendance.view', 'attendance.mark', 'attendance.mark_all'], module: 'attendance', prefix: true },
                { title: 'Period attendance', href: t('attendance/periods'), icon: Timer, can: ['attendance.mark', 'attendance.mark_all', 'attendance.reports'], module: 'attendance', periodMode: true, prefix: true },
                { title: 'Staff attendance', href: t('attendance/staff'), icon: UserCheck, can: ['staff_attendance.view', 'staff_attendance.mark'], module: 'attendance' },
                { title: 'Attendance reports', href: t('attendance/reports'), icon: BarChart3, can: ['attendance.reports', 'staff_attendance.view'], module: 'attendance' },
            ],
        },
        {
            label: 'Examinations',
            items: [
                { title: 'Exams & marks', href: t('exams'), icon: NotebookPen, can: ['exams.view', 'marks.enter', 'marks.enter_all', 'results.calculate', 'report_cards.print'], module: 'exams', prefix: true },
                { title: 'Question bank', href: t('question-bank'), icon: Library, can: ['question_bank.view'], module: 'exams', prefix: true },
                { title: 'Question papers', href: t('question-papers'), icon: FileQuestion, can: ['question_papers.view'], module: 'exams', prefix: true },
            ],
        },
        {
            label: 'Communication',
            items: [
                { title: 'Parent chat', href: t('chat'), icon: MessagesSquare, can: ['chat.use', 'chat.monitor'], chat: true },
                { title: 'Notices', href: t('notices'), icon: Megaphone, can: ['notices.view', 'notices.create', 'notices.edit'], module: 'communication' },
                { title: 'Send messages', href: t('communication/compose'), icon: Send, can: ['messages.bulk'], module: 'communication' },
                { title: 'Outbox', href: t('communication/outbox'), icon: Inbox, can: ['messages.send', 'messages.bulk'], module: 'communication', prefix: true },
                { title: 'Message templates', href: t('communication/templates'), icon: MessageSquareText, can: ['templates.edit'], module: 'communication' },
                { title: 'SMS settings', href: t('communication/sms-settings'), icon: Settings2, can: ['providers.edit'], module: 'communication' },
            ],
        },
        {
            label: 'School life',
            items: [
                { title: 'Diary', href: t('diary'), icon: NotebookPen, can: ['diary.view', 'diary.create'] },
                { title: 'Homework', href: t('homework'), icon: NotebookText, can: ['homework.view', 'homework.create'], module: 'homework', prefix: true },
                { title: 'Calendar', href: t('calendar'), icon: CalendarHeart, can: ['events.view', 'events.create'], module: 'events' },
                { title: 'Library', href: t('library'), icon: BookMarked, can: ['library.view', 'library.issue'], module: 'library' },
                { title: 'Certificates', href: t('certificates'), icon: Award, can: ['certificates.view', 'certificates.create'], module: 'certificates' },
                { title: 'Inventory', href: t('inventory'), icon: Boxes, can: ['inventory.view'], module: 'inventory' },
            ],
        },
        {
            label: 'HR & payroll',
            items: [
                { title: 'Payroll', href: t('payroll'), icon: Calculator, can: ['payroll.view'], module: 'payroll', prefix: true },
                { title: 'Leave', href: t('leave'), icon: CalendarOff, can: ['leave.view', 'leave.apply', 'leave.approve'], module: 'payroll' },
                { title: 'Salary advances', href: t('payroll/advances'), icon: Banknote, can: ['employees.salary.view'], module: 'payroll' },
                { title: 'Salary components', href: t('payroll/components'), icon: Coins, can: ['employees.salary.edit'], module: 'payroll' },
            ],
        },
        {
            label: 'People',
            items: [
                { title: 'Staff', href: t('staff'), icon: IdCard, can: ['employees.view'] },
                { title: 'User accounts', href: t('users'), icon: Users, prefix: true, can: ['users.view'] },
                { title: 'Password requests', href: t('users/password-requests'), icon: KeyRound, can: ['users.reset_password', 'users.edit'] },
                { title: 'Roles', href: t('roles'), icon: ShieldCheck, can: ['roles.view'] },
            ],
        },
        {
            label: 'Institution',
            items: [
                { title: 'Settings', href: t('settings'), icon: Settings, can: ['settings.view', 'settings.edit'] },
                { title: 'Branches', href: t('branches'), icon: Building2, can: ['branches.view', 'branches.edit'] },
                { title: 'Logo & branding', href: t('settings/branding'), icon: Paintbrush, can: ['settings.view', 'settings.edit'] },
                { title: 'Subscription', href: t('billing'), icon: CreditCard, can: ['billing.view'] },
                { title: 'My account', href: '/account', icon: UserCog },
            ],
        },
    ];
}

export function portalNav(slug: string): NavGroup[] {
    const p = (path = '') => tenantUrl(slug, path ? `portal/${path}` : 'portal');
    return [
        {
            label: 'Portal',
            items: [
                { title: 'Home', href: p(), icon: House },
                { title: 'Timetable', href: p('timetable'), icon: CalendarDays },
                { title: 'Attendance', href: p('attendance'), icon: ClipboardCheck },
                { title: 'Diary', href: p('diary'), icon: NotebookPen },
                { title: 'Homework', href: p('homework'), icon: NotebookText, module: 'homework' },
                { title: 'Results', href: p('results'), icon: Award, module: 'exams' },
                { title: 'Fees', href: p('fees'), icon: Wallet, module: 'fees' },
                { title: 'Notices', href: p('notices'), icon: Megaphone, module: 'communication' },
                { title: 'Messages', href: p('chat'), icon: MessagesSquare, chat: true, parentOnly: true },
                { title: 'Profile', href: p('profile'), icon: IdCard },
            ],
        },
        { label: 'Account', items: [{ title: 'My account', href: '/account', icon: UserCog }] },
    ];
}
