<?php

declare(strict_types=1);

use Ibiz\Modules\Hrm\Http\Controllers\CostCentreController;
use Ibiz\Modules\Hrm\Http\Controllers\DepartmentController;
use Ibiz\Modules\Hrm\Http\Controllers\DesignationController;
use Ibiz\Modules\Hrm\Http\Controllers\EmployeeController;
use Ibiz\Modules\Hrm\Http\Controllers\EmploymentTypeController;
use Ibiz\Modules\Hrm\Http\Controllers\GradeController;
use Ibiz\Modules\Hrm\Http\Controllers\HrmAnalyticsController;
use Ibiz\Modules\Hrm\Http\Controllers\HrmMetaController;
use Ibiz\Modules\Hrm\Http\Controllers\OrgChartController;
use Illuminate\Support\Facades\Route;

/*
| HRM module — company-realm management routes.
|
| Registered by ModuleServiceProvider::registerRoutes() under
| throttle:tenant-api, initialize.tenancy.by.header, auth:api,
| ensure.token.tenant.matches, resolve.tenant.scope, module.enabled:hrm
| with prefix api/company/hrm, so the full path is
| api/company/hrm/<resource>. resolve.tenant.scope activates the active
| company connection, so every CompanyScoped HRM model reads and writes the
| company database the active scope points at. Permissions follow the plan
| §7 namespace (hrm:<resource>:<action>). HRM exposes no inbound device
| routes — device ingest lives in the integrations module.
*/

// Module discovery: identity + the caller's granted hrm: permissions.
Route::get('meta', [HrmMetaController::class, 'show'])
    ->name('hrm.meta')
    ->middleware('permission:hrm:employee:view');

// Departments.
Route::get('departments', [DepartmentController::class, 'index'])->name('hrm.departments.index')->middleware('permission:hrm:department:view');
Route::post('departments', [DepartmentController::class, 'store'])->name('hrm.departments.store')->middleware('permission:hrm:department:create');
Route::get('departments/{id}', [DepartmentController::class, 'show'])->name('hrm.departments.show')->middleware('permission:hrm:department:view');
Route::put('departments/{id}', [DepartmentController::class, 'update'])->name('hrm.departments.update')->middleware('permission:hrm:department:edit');
Route::delete('departments/{id}', [DepartmentController::class, 'destroy'])->name('hrm.departments.destroy')->middleware('permission:hrm:department:delete');
Route::post('departments/{id}/restore', [DepartmentController::class, 'restore'])->name('hrm.departments.restore')->middleware('permission:hrm:department:edit');

// Grades.
Route::get('grades', [GradeController::class, 'index'])->name('hrm.grades.index')->middleware('permission:hrm:grade:view');
Route::post('grades', [GradeController::class, 'store'])->name('hrm.grades.store')->middleware('permission:hrm:grade:manage');
Route::get('grades/{id}', [GradeController::class, 'show'])->name('hrm.grades.show')->middleware('permission:hrm:grade:view');
Route::put('grades/{id}', [GradeController::class, 'update'])->name('hrm.grades.update')->middleware('permission:hrm:grade:manage');
Route::delete('grades/{id}', [GradeController::class, 'destroy'])->name('hrm.grades.destroy')->middleware('permission:hrm:grade:manage');
Route::post('grades/{id}/restore', [GradeController::class, 'restore'])->name('hrm.grades.restore')->middleware('permission:hrm:grade:manage');

// Designations.
Route::get('designations', [DesignationController::class, 'index'])->name('hrm.designations.index')->middleware('permission:hrm:designation:view');
Route::post('designations', [DesignationController::class, 'store'])->name('hrm.designations.store')->middleware('permission:hrm:designation:manage');
Route::get('designations/{id}', [DesignationController::class, 'show'])->name('hrm.designations.show')->middleware('permission:hrm:designation:view');
Route::put('designations/{id}', [DesignationController::class, 'update'])->name('hrm.designations.update')->middleware('permission:hrm:designation:manage');
Route::delete('designations/{id}', [DesignationController::class, 'destroy'])->name('hrm.designations.destroy')->middleware('permission:hrm:designation:manage');
Route::post('designations/{id}/restore', [DesignationController::class, 'restore'])->name('hrm.designations.restore')->middleware('permission:hrm:designation:manage');

// Employment types.
Route::get('employment-types', [EmploymentTypeController::class, 'index'])->name('hrm.employment-types.index')->middleware('permission:hrm:employment_type:view');
Route::post('employment-types', [EmploymentTypeController::class, 'store'])->name('hrm.employment-types.store')->middleware('permission:hrm:employment_type:manage');
Route::get('employment-types/{id}', [EmploymentTypeController::class, 'show'])->name('hrm.employment-types.show')->middleware('permission:hrm:employment_type:view');
Route::put('employment-types/{id}', [EmploymentTypeController::class, 'update'])->name('hrm.employment-types.update')->middleware('permission:hrm:employment_type:manage');
Route::delete('employment-types/{id}', [EmploymentTypeController::class, 'destroy'])->name('hrm.employment-types.destroy')->middleware('permission:hrm:employment_type:manage');
Route::post('employment-types/{id}/restore', [EmploymentTypeController::class, 'restore'])->name('hrm.employment-types.restore')->middleware('permission:hrm:employment_type:manage');

// Employees.
Route::get('employees', [EmployeeController::class, 'index'])->name('hrm.employees.index')->middleware('permission:hrm:employee:view');
Route::post('employees', [EmployeeController::class, 'store'])->name('hrm.employees.store')->middleware('permission:hrm:employee:create');
Route::get('employees/{id}', [EmployeeController::class, 'show'])->name('hrm.employees.show')->middleware('permission:hrm:employee:view');
Route::put('employees/{id}', [EmployeeController::class, 'update'])->name('hrm.employees.update')->middleware('permission:hrm:employee:edit');
Route::delete('employees/{id}', [EmployeeController::class, 'destroy'])->name('hrm.employees.destroy')->middleware('permission:hrm:employee:delete');
Route::post('employees/{id}/restore', [EmployeeController::class, 'restore'])->name('hrm.employees.restore')->middleware('permission:hrm:employee:edit');
Route::post('employees/{id}/link-login', [EmployeeController::class, 'linkLogin'])->name('hrm.employees.link-login')->middleware('permission:hrm:employee:edit');
Route::post('employees/{id}/terminate', [EmployeeController::class, 'terminate'])->name('hrm.employees.terminate')->middleware('permission:hrm:employee:terminate');

// Cost centres (plan §16 H13).
Route::get('cost-centres', [CostCentreController::class, 'index'])->name('hrm.cost-centres.index')->middleware('permission:hrm:cost_centre:view');
Route::post('cost-centres', [CostCentreController::class, 'store'])->name('hrm.cost-centres.store')->middleware('permission:hrm:cost_centre:create');
Route::get('cost-centres/{id}', [CostCentreController::class, 'show'])->name('hrm.cost-centres.show')->middleware('permission:hrm:cost_centre:view');
Route::put('cost-centres/{id}', [CostCentreController::class, 'update'])->name('hrm.cost-centres.update')->middleware('permission:hrm:cost_centre:edit');
Route::delete('cost-centres/{id}', [CostCentreController::class, 'destroy'])->name('hrm.cost-centres.destroy')->middleware('permission:hrm:cost_centre:delete');
Route::post('cost-centres/{id}/restore', [CostCentreController::class, 'restore'])->name('hrm.cost-centres.restore')->middleware('permission:hrm:cost_centre:edit');

// Org chart + HR analytics (plan §16 H13) — read-only.
Route::get('org-chart', [OrgChartController::class, 'index'])->name('hrm.org-chart')->middleware('permission:hrm:org_chart:view');
Route::get('analytics', [HrmAnalyticsController::class, 'index'])->name('hrm.analytics')->middleware('permission:hrm:analytics:view');
