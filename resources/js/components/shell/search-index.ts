/**
 * Extra words and in-page sections for the search box (Ctrl+K).
 *
 * Entries are keyed by the menu link without the school part:
 *   /app/al-noor/settings → "t:settings", /admin/settings → "a:settings", /account → "account".
 * A section is only offered when its menu item is visible to the person, so search
 * never shows more than the sidebar does. Roman Urdu words are included on purpose
 * ("hazri", "tankhwah", "challan") because that is how many staff type.
 */

export type SearchSection = {
    title: string;
    /** Element id on the page, or the tab name (#attendance). */
    hash?: string;
    keywords?: string;
    /** Extra permission needed for this section (on top of the menu item's own). */
    can?: string[];
};

export function searchKey(href: string): string {
    return href.replace(/^\/app\/[^/]+\/?/, 't:').replace(/^\/admin\/?/, 'a:').replace(/^\//, '');
}

export const KEYWORDS: Record<string, string> = {
    // School
    't:dashboard': 'home overview summary today',
    't:reports': 'report print export excel pdf list summary',
    't:academics/sessions': 'academic year session new year',
    't:academics/classes': 'class section grade jamaat',
    't:academics/subjects': 'subject course book mazmoon',
    't:academics/class-subjects': 'assign subjects teacher class subject',
    't:academics/periods': 'period bell timing lecture',
    't:academics/timetable': 'time table schedule routine',
    't:students': 'student pupil child admission list search talib bachay roll',
    't:students/create': 'admission new student enroll register dakhla',
    't:students/promotion': 'promote next class pass result year end',
    't:users/password-requests': 'forgot password reset locked account unlock login problem',
    't:students/logins': 'parent login student login password slip account portal app class waldain',
    't:students/import': 'excel csv upload bulk import students',
    't:fees/collect': 'fee collect payment cash receive challan voucher deposit',
    't:fees/invoices': 'invoice challan voucher dues unpaid defaulter',
    't:fees/generate': 'generate monthly fee challan voucher bill',
    't:fees/payments': 'receipt paid payment history',
    't:fees/structure': 'fee structure amount class fee tuition',
    't:accounts/expenses': 'expense spending kharcha bill',
    't:accounts/income': 'income other donation',
    't:accounts/cashbook': 'cash book balance ledger',
    't:accounts/reports': 'finance profit loss income expense report',
    't:attendance': 'attendance hazri haziri present absent mark',
    't:attendance/periods': 'period attendance lecture hazri',
    't:attendance/staff': 'staff teacher attendance hazri late',
    't:attendance/reports': 'attendance report monthly register hazri',
    't:exams': 'exam test marks result report card imtihan natija paper',
    't:question-bank': 'questions mcq bank',
    't:question-papers': 'paper test print question paper',
    't:chat': 'chat message parents whatsapp',
    't:notices': 'notice announcement circular',
    't:communication/compose': 'sms message send bulk text',
    't:communication/outbox': 'sent sms messages history status',
    't:communication/templates': 'sms template message text',
    't:communication/sms-settings': 'sms gateway phone sim provider',
    't:diary': 'diary daily note',
    't:homework': 'homework task assignment kaam',
    't:calendar': 'calendar event holiday chutti vacation',
    't:library': 'library book issue return',
    't:certificates': 'certificate leaving character school leaving slc',
    't:inventory': 'stock item store inventory',
    't:payroll': 'salary payroll payslip pay tankhwah tankhah wages',
    't:leave': 'leave chutti off application',
    't:payroll/advances': 'advance loan salary',
    't:payroll/components': 'allowance deduction salary component bonus',
    't:staff': 'staff teacher employee ustad',
    't:users': 'user login account password sign in',
    't:roles': 'role permission access rights',
    't:settings': 'settings options setup',
    't:branches': 'branch campus',
    't:settings/branding': 'logo colour color brand',
    't:billing': 'subscription plan upgrade payment package renew',
    // Portal
    't:portal/fees': 'fee challan dues paid',
    't:portal/results': 'result marks report card natija',
    't:portal/attendance': 'attendance hazri',
    't:portal/chat': 'message teacher chat',
    // Super Admin
    'a:': 'home overview',
    'a:applications': 'new school signup request approve application',
    'a:institutions': 'school institution tenant',
    'a:school-backups': 'deleted school restore backup',
    'a:payments': 'payment subscription verify',
    'a:quotations': 'quotation quote price offer',
    'a:marketing': 'marketing email outreach prospects schools leads campaign advertise introduce templates follow up replies',
    'a:plans': 'plan package price',
    'a:website/pages': 'website page content cms',
    'a:website/faqs': 'faq question',
    'a:website/testimonials': 'review testimonial',
    'a:website/menus': 'menu header footer links',
    'a:website/messages': 'contact message inbox enquiry',
    'a:appearance': 'theme colour color logo look design',
    'a:settings': 'settings platform',
    'a:emails': 'email template mail welcome',
    'a:system': 'status health server version backup',
    'a:security': 'locked account blocked unlock wrong password attack hacking login alert',
    account: 'profile my account',
};

export const SECTIONS: Record<string, SearchSection[]> = {
    't:settings': [
        { title: 'Institution profile', hash: 'profile', keywords: 'school name phone email address city' },
        { title: 'School day and working days', hash: 'academic', keywords: 'working days off days timing start end week sunday' },
        { title: 'Admission number', hash: 'students', keywords: 'admission prefix number required fields' },
        { title: 'Fee receipts', hash: 'receipts', keywords: 'receipt prefix paper size thermal a4 a5 footer' },
        { title: 'Fee rules and late fee', hash: 'fees', keywords: 'late fee fine jurmana due date grace invoice prefix fee message' },
        { title: 'Payroll rules', hash: 'payroll', keywords: 'salary deduction absent late deduct day tankhwah' },
        { title: 'Grading and pass marks', hash: 'grading', keywords: 'grade pass percentage fail rule' },
        { title: 'Attendance rules', hash: 'attendance', keywords: 'auto absent unmarked attendance hazri rules' },
        { title: 'Record locking', hash: 'locking', keywords: 'lock read only edit after save same day' },
        { title: 'Notifications and reminders', hash: 'notifications', keywords: 'sms reminder fee reminder result sms homework reminder urdu' },
        { title: 'Parent–teacher chat settings', hash: 'chat', keywords: 'chat quiet hours on off' },
    ],
    't:users': [
        { title: 'Default password', hash: 'default-password', keywords: 'default password reset new login', can: ['users.edit', 'users.reset_password'] },
        { title: 'Reset a password', keywords: 'reset forgot password login', can: ['users.edit', 'users.reset_password'] },
    ],
    't:students': [{ title: 'Reset parent or student password', keywords: 'parent login student login reset password forgot', can: ['users.reset_password', 'users.edit'] }],
    'a:settings': [
        { title: 'Mobile wallet accounts', hash: 'wallets', keywords: 'jazzcash easypaisa wallet payment account' },
        { title: 'Bank transfer details', hash: 'bank', keywords: 'bank iban account payment' },
        { title: 'Require email verification', hash: 'security', keywords: 'confirm email verify security' },
        { title: 'Search engines and AI (Google, Bing)', hash: 'search-engines', keywords: 'seo google search console bing webmaster verify sitemap indexnow chatgpt ai llms' },
        { title: 'Security alert email', hash: 'security', keywords: 'alert gmail wrong password locked notify' },
        { title: 'Email delivery', hash: 'email', keywords: 'smtp mail sender email' },
    ],
    'a:system': [
        { title: 'Database backups', hash: 'backups', keywords: 'backup download database' },
        { title: 'Off-server backup copy', hash: 'offsite', keywords: 'backup email offsite off site copy gmail encrypted zip' },
        { title: 'Release and version', hash: 'application', keywords: 'version release php laravel debug' },
        { title: 'Slow pages', hash: 'slow', keywords: 'slow speed performance' },
        { title: 'Recent errors', hash: 'errors', keywords: 'error log bug crash' },
    ],
    'a:emails': [{ title: 'Preview or send a test email', keywords: 'test email preview template' }],
    'a:marketing': [
        { title: 'Marketing templates', hash: 'templates', keywords: 'email template intro follow up message' },
        { title: 'Marketing settings', hash: 'settings', keywords: 'daily limit working hours follow up days imap inbox replies sender name' },
    ],
    account: [
        { title: 'Change my password', hash: 'password', keywords: 'password change mera password' },
        { title: 'Signed-in devices', hash: 'devices', keywords: 'device phone logout sign out session' },
        { title: 'My profile', hash: 'profile', keywords: 'name photo phone email profile' },
    ],
};
