export interface PublicPlan {
  id: number;
  name: string;
  slug: string;
  description: string;
  max_students: number;
  max_staff: number;
  max_branches: number;
  features_json: string[];
}

export interface TestimonialItem {
  id: number;
  author_name: string;
  role: string;
  institution_name: string;
  quote: string;
  is_placeholder: boolean;
}

export const DEFAULT_PUBLIC_PLANS: PublicPlan[] = [
  {
    id: 1,
    name: 'Starter',
    slug: 'starter',
    description: 'Ideal for growing local schools, coaching & tuition centres.',
    max_students: 150,
    max_staff: 20,
    max_branches: 1,
    features_json: [
      '1 Campus / Branch',
      '7-Step Student & Staff Registration',
      'Fee Challans & PKR Ledger',
      'Daily Attendance & Results',
    ],
  },
  {
    id: 2,
    name: 'Professional',
    slug: 'professional',
    description: 'Built for established schools & multi-batch academies.',
    max_students: 400,
    max_staff: 50,
    max_branches: 2,
    features_json: [
      'Up to 2 Branches / Campuses',
      'Question Bank & A4 Paper Generator',
      'Bilingual English + Urdu Exam Papers',
      'Salary & Payroll Processing',
    ],
  },
  {
    id: 3,
    name: 'Business',
    slug: 'business',
    description: 'Complete multi-branch ERP with Parent & Student Portals.',
    max_students: 1000,
    max_staff: 120,
    max_branches: 5,
    features_json: [
      'Up to 5 Branches / Campuses',
      'Parent & Student Self-Service Portals',
      'Library, Inventory & Transport',
      'Custom Fields & Audit Logs',
    ],
  },
  {
    id: 4,
    name: 'Enterprise',
    slug: 'enterprise',
    description: 'For large school networks & multi-city academy chains.',
    max_students: 5000,
    max_staff: 500,
    max_branches: 20,
    features_json: [
      'Up to 20 Branches / Campuses',
      'Dedicated Onboarding & Priority Support',
      'Custom Role & Permission Matrix',
      'Scheduled Backups & Full Exports',
    ],
  },
];

export const DEFAULT_TESTIMONIALS: TestimonialItem[] = [
  {
    id: 1,
    author_name: 'Principal (Illustrative Placeholder)',
    role: 'School Principal',
    institution_name: 'Model Public School (Demo)',
    quote: 'Replacing paper fee registers with automated PKR challans and instant defaulter tracking saved our admin staff hours every week.',
    is_placeholder: true,
  },
  {
    id: 2,
    author_name: 'Director (Illustrative Placeholder)',
    role: 'Academy Director',
    institution_name: 'Scholars Science Academy (Demo)',
    quote: 'Managing morning and evening batches alongside our Question Bank and bilingual A4 paper generator streamlined our weekly test series.',
    is_placeholder: true,
  },
  {
    id: 3,
    author_name: 'Administrator (Illustrative Placeholder)',
    role: 'HR & Accounts Lead',
    institution_name: 'City Coaching Centre (Demo)',
    quote: 'Individual employee salary structures, advance deductions, and monthly payroll snapshots removed all end-of-month calculation errors.',
    is_placeholder: true,
  },
];

export const DEFAULT_FAQS = [
  {
    q: 'How does the ERP work for both Schools and Academies?',
    a: 'Schools use Academic Sessions, Classes, and Sections, while Academies and Coaching Centres can use Courses, Batches, and Morning/Evening shifts—without forcing one into the other.',
  },
  {
    q: 'What institution types are supported?',
    a: 'Schools, Private Academies, Coaching Centres, Tuition Centres, and Educational Institutes with single or multiple branches.',
  },
  {
    q: 'How do subscription plans and quotes work?',
    a: 'Every institution has unique student and branch needs. Submit a "Request for Quote" or register for a 7-day free trial (activated after Super Admin review), and we will tailor your PKR plan.',
  },
  {
    q: 'Is our institution data isolated and secure?',
    a: 'Yes. Every institution operates in its own isolated workspace (yourdomain.store/app/your-slug) with strict server-side tenant isolation and role-based permissions.',
  },
  {
    q: 'Can different students have different fee structures?',
    a: 'Yes. During registration or anytime later, you can load a template and customize tuition, admission, transport, discounts, scholarships, or installments per student.',
  },
  {
    q: 'Can each teacher or employee have a custom salary?',
    a: 'Yes. Every employee has an individual salary structure with customizable allowances, deductions, effective dates, and immutable payroll history.',
  },
  {
    q: 'How does the Question Paper Generator work?',
    a: 'You can build a Question Bank with MCQs, short/long questions, math, and images, and generate A4 PDFs manually or automatically—including bilingual English + Urdu questions.',
  },
  {
    q: 'What happens if our subscription expires?',
    a: 'You receive a 3-day grace period with full access and warnings. Afterward, your account enters Read-Only mode so your data is never lost, and normal access restores upon renewal.',
  },
];
