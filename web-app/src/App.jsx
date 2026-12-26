import { lazy, Suspense } from 'react';
import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom';
import { AuthProvider } from './context/AuthContext';
import { AppErrorBoundary, PageLoadingFallback } from './components/AppStatusScreens';
import { ProtectedRoute } from './components/ProtectedRoute';
import { EmployeeOnboardingRoute } from './components/EmployeeOnboardingRoute';
import LoginPage from './pages/LoginPage';
import GoogleAuthCallbackPage from './pages/GoogleAuthCallbackPage';
import { RemittanceAlertHost } from './components/RemittanceAlertHost';
import { EmployeeLeaveReminderHost } from './components/EmployeeLeaveReminderHost';
import { PersistentLayout } from './components/Layout';
import { lazyRetry } from './utils/lazyRetry';
import { preloadAdminHome } from './utils/preloadAdminHome';
import AdminSchedulesPage from './pages/AdminSchedulesPage';

preloadAdminHome();

const AdminReportsPage = lazy(lazyRetry(() => import('./pages/AdminReportsPage')));
const AdminAdRevenueReportPage = lazy(lazyRetry(() => import('./pages/AdminAdRevenueReportPage')));
const AdminAccountingPage = lazy(lazyRetry(() => import('./pages/AdminAccountingPage')));
const AdminMonthDataRepairPage = lazy(lazyRetry(() => import('./pages/AdminMonthDataRepairPage')));
const AdminPerformancePage = lazy(lazyRetry(() => import('./pages/AdminPerformancePage')));
const AdminStaffPage = lazy(lazyRetry(() => import('./pages/AdminStaffPage')));
const AdminRegionalSchedulingPage = lazy(lazyRetry(() => import('./pages/AdminRegionalSchedulingPage')));
const AdminLeaveCalendarPage = lazy(lazyRetry(() => import('./pages/AdminLeaveCalendarPage')));
const AdminScheduleDayPage = lazy(lazyRetry(() => import('./pages/AdminScheduleDayPage')));
const AdminProjectsPage = lazy(lazyRetry(() => import('./pages/AdminProjectsPage')));
const EmergencyMaintenancePage = lazy(lazyRetry(() => import('./pages/EmergencyMaintenancePage')));
const PhoneLookupPage = lazy(lazyRetry(() => import('./pages/PhoneLookupPage')));
const AdminCustomerWashReminderPage = lazy(lazyRetry(() => import('./pages/AdminCustomerWashReminderPage')));
const MaintenanceRecordsPage = lazy(lazyRetry(() => import('./pages/MaintenanceRecordsPage')));
const MailTrackingPage = lazy(lazyRetry(() => import('./pages/MailTrackingPage')));
const RemittanceTrackingPage = lazy(lazyRetry(() => import('./pages/RemittanceTrackingPage')));
const EmployeeTodayTasksPage = lazy(lazyRetry(() => import('./pages/EmployeeTodayTasksPage')));
const EmployeeCalendarPage = lazy(lazyRetry(() => import('./pages/EmployeeCalendarPage')));
const EmployeeDailyReportPage = lazy(lazyRetry(() => import('./pages/EmployeeDailyReportPage')));
const EmployeeReportHistoryPage = lazy(lazyRetry(() => import('./pages/EmployeeReportHistoryPage')));
const EmployeeMonthlySummaryPage = lazy(lazyRetry(() => import('./pages/EmployeeMonthlySummaryPage')));
const EmployeeMaintenanceReportPage = lazy(lazyRetry(() => import('./pages/EmployeeMaintenanceReportPage')));
const EmployeeLeavePage = lazy(lazyRetry(() => import('./pages/EmployeeLeavePage')));
const EmployeeSettingsPage = lazy(lazyRetry(() => import('./pages/EmployeeSettingsPage')));
const EmployeeOnboardingPage = lazy(lazyRetry(() => import('./pages/EmployeeOnboardingPage')));
const EmployeeRulesPage = lazy(lazyRetry(() => import('./pages/EmployeeRulesPage')));

function RouteLoadingScreen() {
  return <PageLoadingFallback />;
}

export default function App() {
  return (
    <AppErrorBoundary>
      <AuthProvider>
        <BrowserRouter basename={import.meta.env.BASE_URL.replace(/\/$/, '') || '/spa'}>
          <RemittanceAlertHost />
          <EmployeeLeaveReminderHost />
          <Suspense fallback={<RouteLoadingScreen />}>
            <Routes>
              <Route path="/login" element={<LoginPage />} />
              <Route path="/login/google-callback" element={<GoogleAuthCallbackPage />} />

              <Route element={<ProtectedRoute permission="employee.schedules" />}>
                <Route path="/employee/onboarding" element={<EmployeeOnboardingPage />} />
              </Route>

              <Route element={<ProtectedRoute />}>
                <Route element={<PersistentLayout />}>
                  <Route element={<ProtectedRoute permission="reports.view" />}>
                    <Route path="/admin" element={<AdminReportsPage />} />
                    <Route path="/finance" element={<AdminReportsPage />} />
                    <Route path="/admin/ad-revenue-report" element={<AdminAdRevenueReportPage />} />
                  </Route>

                  <Route element={<ProtectedRoute permission="accounting.manage" />}>
                    <Route path="/admin/accounting" element={<AdminAccountingPage />} />
                    <Route path="/admin/performance" element={<AdminPerformancePage />} />
                  </Route>

                  <Route element={<ProtectedRoute permission="data.repair" />}>
                    <Route path="/admin/data-repair" element={<AdminMonthDataRepairPage />} />
                  </Route>

                  <Route element={<ProtectedRoute permission="staff.manage" />}>
                    <Route path="/admin/staff" element={<AdminStaffPage />} />
                    <Route path="/admin/employees" element={<Navigate to="/admin/staff" replace />} />
                  </Route>

                  <Route element={<ProtectedRoute permission="schedules.manage" />}>
                    <Route path="/admin/schedules" element={<AdminSchedulesPage />} />
                    <Route path="/admin/regional-scheduling" element={<AdminRegionalSchedulingPage />} />
                    <Route path="/admin/schedules/day/:date" element={<AdminScheduleDayPage />} />
                    <Route path="/admin/leaves" element={<AdminLeaveCalendarPage />} />
                    <Route path="/admin/projects" element={<AdminProjectsPage />} />
                    <Route path="/admin/customer-wash-reminders" element={<AdminCustomerWashReminderPage />} />
                  </Route>

                  <Route element={<ProtectedRoute permission="phone.lookup" />}>
                    <Route path="/admin/phone-lookup" element={<PhoneLookupPage />} />
                  </Route>

                  <Route element={<ProtectedRoute permission="maintenance.manage" />}>
                    <Route path="/admin/emergency-maintenance" element={<EmergencyMaintenancePage />} />
                    <Route path="/admin/maintenance" element={<MaintenanceRecordsPage />} />
                  </Route>

                  <Route element={<ProtectedRoute permission="mail.tracking" />}>
                    <Route path="/admin/mail-tracking" element={<MailTrackingPage />} />
                  </Route>

                  <Route element={<ProtectedRoute permission="remittance.track" />}>
                    <Route path="/admin/remittance-tracking" element={<RemittanceTrackingPage />} />
                  </Route>

                  <Route element={<EmployeeOnboardingRoute />}>
                    <Route element={<ProtectedRoute permission="employee.schedules" />}>
                      <Route path="/employee" element={<EmployeeTodayTasksPage />} />
                      <Route path="/employee/calendar" element={<EmployeeCalendarPage />} />
                      <Route path="/employee/leaves" element={<EmployeeLeavePage />} />
                      <Route path="/employee/reports" element={<EmployeeDailyReportPage />} />
                      <Route path="/employee/reports/history" element={<EmployeeReportHistoryPage />} />
                      <Route path="/employee/summary" element={<EmployeeMonthlySummaryPage />} />
                      <Route path="/employee/settings" element={<EmployeeSettingsPage />} />
                      <Route path="/employee/rules" element={<EmployeeRulesPage />} />
                    </Route>
                  </Route>

                  <Route element={<EmployeeOnboardingRoute />}>
                    <Route element={<ProtectedRoute permission="employee.maintenance" />}>
                      <Route path="/employee/maintenance" element={<EmployeeMaintenanceReportPage />} />
                    </Route>
                  </Route>
                </Route>
              </Route>

              <Route path="*" element={<Navigate to="/login" replace />} />
            </Routes>
          </Suspense>
        </BrowserRouter>
      </AuthProvider>
    </AppErrorBoundary>
  );
}
