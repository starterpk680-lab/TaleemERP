import React from 'react';
import { BrowserRouter, Route, Routes } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { BrandingProvider } from './context/BrandingContext';
import { ToastProvider } from './context/ToastContext';
import { HomePage } from './pages/public/HomePage';
import {
  AboutPage,
  FeaturesPage,
  HowItWorksPage,
  LegalPage,
  PricingPage,
  SolutionsPage,
} from './pages/public/SubPages';
import { ContactPage } from './pages/public/ContactPage';
import { RegisterInstitutionPage } from './pages/public/RegisterInstitutionPage';
import {
  ForgotPasswordPage,
  LoginPage,
  ResetPasswordPage,
  VerifyOtpPage,
} from './pages/auth/AuthPages';
import { SuperAdminLayout } from './pages/super-admin/SuperAdminLayout';
import { SuperAdminDashboard } from './pages/super-admin/SuperAdminDashboard';
import {
  ApplicationsPage,
  InstitutionsAndSubscriptionsPage,
} from './pages/super-admin/ApplicationsAndInstitutions';
import {
  BrandingSettingsPage,
  PaymentVerificationPage,
} from './pages/super-admin/PaymentsAndBranding';
import {
  CmsManagementPage,
  SuperAdminOperationsPage,
} from './pages/super-admin/CmsAndOperations';
import { InstitutionLayout } from './pages/institution/InstitutionLayout';
import { InstitutionDashboard } from './pages/institution/InstitutionDashboard';
import {
  AcademicsPage,
  BranchesPage,
  CustomFieldsPage,
} from './pages/institution/BranchesAndAcademics';
import { StudentRegistrationWizard } from './pages/institution/StudentRegistrationWizard';
import {
  StudentProfilePage,
  StudentsDirectoryPage,
} from './pages/institution/StudentsDirectoryAndProfile';
import { StaffRegistrationWizard } from './pages/institution/StaffRegistrationWizard';
import {
  EmployeeProfilePage,
  StaffDirectoryPage,
} from './pages/institution/StaffDirectoryAndProfile';
import { AttendancePage } from './pages/institution/AttendancePage';
import { FeeManagementPage } from './pages/institution/FeeManagementPage';
import { PayrollPage } from './pages/institution/PayrollPage';
import { ExamsAndPaperPage } from './pages/institution/ExamsAndPaperPage';
import { TimetableAndHomeworkPage } from './pages/institution/TimetableAndHomeworkPage';
import {
  ParentPortalPage,
  StudentPortalPage,
} from './pages/institution/ParentAndStudentPortals';
import { ExtendedOperationsPage } from './pages/institution/ExtendedOperationsPage';
import {
  InstitutionSettingsPage,
  ReportsPage,
} from './pages/institution/ReportsAndSettingsPage';
import { SubscriptionPage } from './pages/institution/SubscriptionPage';
import { InstitutionBackupsPage } from './pages/institution/InstitutionBackupsPage';
import { SuperAdminBackupsPage } from './pages/super-admin/BackupsPage';

const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      refetchOnWindowFocus: false,
      retry: 1,
    },
  },
});

export const App: React.FC = () => {
  return (
    <QueryClientProvider client={queryClient}>
      <BrandingProvider>
        <ToastProvider>
          <BrowserRouter>
            <Routes>
              {/* Public Marketing Website */}
              <Route path="/" element={<HomePage />} />
              <Route path="/features" element={<FeaturesPage />} />
              <Route path="/solutions" element={<SolutionsPage />} />
              <Route path="/for-schools" element={<SolutionsPage focus="schools" />} />
              <Route path="/for-academies" element={<SolutionsPage focus="academies" />} />
              <Route path="/how-it-works" element={<HowItWorksPage />} />
              <Route path="/pricing" element={<PricingPage />} />
              <Route path="/about" element={<AboutPage />} />
              <Route path="/contact" element={<ContactPage />} />
              <Route path="/register-institution" element={<RegisterInstitutionPage />} />
              <Route path="/privacy-policy" element={<LegalPage title="Privacy Policy" />} />
              <Route path="/terms" element={<LegalPage title="Terms & Conditions" />} />
              <Route path="/refund-policy" element={<LegalPage title="Refund Policy" />} />

              {/* Split-Screen Authentication */}
              <Route path="/login" element={<LoginPage />} />
              <Route path="/forgot-password" element={<ForgotPasswordPage />} />
              <Route path="/verify-otp" element={<VerifyOtpPage />} />
              <Route path="/reset-password" element={<ResetPasswordPage />} />

              {/* Super Admin Control Panel (18 Tabs) */}
              <Route path="/admin" element={<SuperAdminLayout />}>
                <Route index element={<SuperAdminDashboard />} />
                <Route path="institutions" element={<InstitutionsAndSubscriptionsPage mode="institutions" />} />
                <Route path="applications" element={<ApplicationsPage />} />
                <Route path="plans" element={<InstitutionsAndSubscriptionsPage mode="plans" />} />
                <Route path="subscriptions" element={<InstitutionsAndSubscriptionsPage mode="subscriptions" />} />
                <Route path="payments" element={<PaymentVerificationPage />} />
                <Route path="analytics" element={<SuperAdminDashboard analyticsOnly />} />
                <Route path="users" element={<SuperAdminOperationsPage section="users" />} />
                <Route path="tickets" element={<SuperAdminOperationsPage section="tickets" />} />
                <Route path="announcements" element={<SuperAdminOperationsPage section="announcements" />} />
                <Route path="notifications" element={<SuperAdminOperationsPage section="notifications" />} />
                <Route path="cms" element={<CmsManagementPage />} />
                <Route path="branding" element={<BrandingSettingsPage />} />
                <Route path="coupons" element={<SuperAdminOperationsPage section="coupons" />} />
                <Route path="reports" element={<SuperAdminOperationsPage section="reports" />} />
                <Route path="backups" element={<SuperAdminBackupsPage />} />
                <Route path="logs" element={<SuperAdminOperationsPage section="logs" />} />
                <Route path="settings" element={<SuperAdminOperationsPage section="settings" />} />
                <Route path="profile" element={<SuperAdminOperationsPage section="profile" />} />
              </Route>

              {/* Institution Workspace (/app/:slug/*) */}
              <Route path="/app/:slug" element={<InstitutionLayout />}>
                <Route index element={<InstitutionDashboard />} />
                <Route path="branches" element={<BranchesPage />} />
                <Route path="academics" element={<AcademicsPage />} />
                <Route path="custom-fields" element={<CustomFieldsPage />} />
                <Route path="students" element={<StudentsDirectoryPage />} />
                <Route path="students/register" element={<StudentRegistrationWizard />} />
                <Route path="students/:id" element={<StudentProfilePage />} />
                <Route path="staff" element={<StaffDirectoryPage />} />
                <Route path="staff/register" element={<StaffRegistrationWizard />} />
                <Route path="staff/:id" element={<EmployeeProfilePage />} />
                <Route path="attendance" element={<AttendancePage />} />
                <Route path="fees" element={<FeeManagementPage />} />
                <Route path="payroll" element={<PayrollPage />} />
                <Route path="exams" element={<ExamsAndPaperPage />} />
                <Route path="timetable-homework" element={<TimetableAndHomeworkPage />} />
                <Route path="parent" element={<ParentPortalPage />} />
                <Route path="student" element={<StudentPortalPage />} />
                <Route path="operations" element={<ExtendedOperationsPage />} />
                <Route path="reports" element={<ReportsPage />} />
                <Route path="settings" element={<InstitutionSettingsPage />} />
                <Route path="subscription" element={<SubscriptionPage />} />
                <Route path="backups" element={<InstitutionBackupsPage />} />
              </Route>
            </Routes>
          </BrowserRouter>
        </ToastProvider>
      </BrandingProvider>
    </QueryClientProvider>
  );
};

export default App;
