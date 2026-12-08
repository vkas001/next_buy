---
paths:
  - 'packages/modules/hrm/**'
---

# Hrm

## HRM module conventions (company tier, contracts-only)
HRM (ibiz/hrm-module, packages/modules/hrm) is a company-tier module: all hrm_* tables live in database/migrations/company and every model uses App\Traits\CompanyScoped (no tenant_id/company_id, isolation is by company DB). Money columns are signed INTEGER minor units (*_minor), rates/percent are decimal, durations are integer minutes; AD dates that have a BS counterpart persist *_bs. Permissions are hrm:<resource>:<action> (payloads/permissions.yaml + a matching 'HRM' domain in app/Services/AccessControl/PermissionRegistry); self-service is separate (hrm:attendance:self, hrm:leave_request:self, hrm:payslip:self). Do NOT import another module's models — platform refs (branches/users) are validated with the companyExists() closure in Http/Requests/Concerns/ValidatesHrmInput (company connection). HRM owns no device routes/registry: biometric ingest lives in the integrations module and HRM consumes it via the AttendancePunchSink/EmployeeDirectory/BiometricSubjectDirectory contracts. Routes register through the base ModuleServiceProvider (api/company/hrm, module.enabled:hrm).

## HRM routes need a company context; soft-delete tombstones codes
HRM is company-tier (CompanyScoped), so every route must run behind an active company context. HrmServiceProvider overrides registerRoutes() to add Ibiz\Modules\Hrm\Http\Middleware\RequireCompanyContext after resolve.tenant.scope (do NOT reuse require.tenant.context — it also demands branch_id + fiscal_year_id, which HRM masters don't have). Without it, CompanyScoped models fall back to the tenant connection and hit non-existent hrm_* tables. Also: AbstractHrmMasterController tombstones `code`/`employee_code` (`#deleted-<id>`) on soft delete, because the tables carry a plain DB unique index — unique/exists validation for these columns uses ->whereNull('deleted_at'), so releasing the code on delete is what keeps validation and the DB consistent.
