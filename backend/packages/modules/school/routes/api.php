<?php

declare(strict_types=1);

// School module routes — registered under module.enabled:school middleware.
// The module prefix (api/company/school) is applied by ModuleServiceProvider.

use Ibiz\Modules\School\Http\Controllers\SchoolAcademicYearController;
use Ibiz\Modules\School\Http\Controllers\SchoolAdmissionApplicationController;
use Ibiz\Modules\School\Http\Controllers\SchoolAdmissionEnquiryController;
use Ibiz\Modules\School\Http\Controllers\SchoolAttendanceController;
use Ibiz\Modules\School\Http\Controllers\SchoolAttendanceLeaveController;
use Ibiz\Modules\School\Http\Controllers\SchoolAttendanceSettingController;
use Ibiz\Modules\School\Http\Controllers\SchoolClassController;
use Ibiz\Modules\School\Http\Controllers\SchoolExaminationController;
use Ibiz\Modules\School\Http\Controllers\SchoolExamMarkController;
use Ibiz\Modules\School\Http\Controllers\SchoolExamSubjectController;
use Ibiz\Modules\School\Http\Controllers\SchoolFeeHeadController;
use Ibiz\Modules\School\Http\Controllers\SchoolFeeInvoiceController;
use Ibiz\Modules\School\Http\Controllers\SchoolFeeStructureController;
use Ibiz\Modules\School\Http\Controllers\SchoolGradingSchemeController;
use Ibiz\Modules\School\Http\Controllers\SchoolHolidayController;
use Ibiz\Modules\School\Http\Controllers\SchoolHostelAllocationController;
use Ibiz\Modules\School\Http\Controllers\SchoolHostelController;
use Ibiz\Modules\School\Http\Controllers\SchoolHostelRoomController;
use Ibiz\Modules\School\Http\Controllers\SchoolReportCardController;
use Ibiz\Modules\School\Http\Controllers\SchoolSectionController;
use Ibiz\Modules\School\Http\Controllers\SchoolSectionSubjectController;
use Ibiz\Modules\School\Http\Controllers\SchoolStudentController;
use Ibiz\Modules\School\Http\Controllers\SchoolSubjectController;
use Ibiz\Modules\School\Http\Controllers\SchoolTimetableController;
use Ibiz\Modules\School\Http\Controllers\SchoolTransportAssignmentController;
use Ibiz\Modules\School\Http\Controllers\SchoolTransportRouteController;
use Ibiz\Modules\School\Http\Controllers\SchoolTransportStopController;
use Illuminate\Support\Facades\Route;

// --- Academic years ----------------------------------------------------------
Route::get('academic-years', [SchoolAcademicYearController::class, 'index'])->name('school.academic-years.index')->middleware('permission:school:academic_year:view');
Route::post('academic-years', [SchoolAcademicYearController::class, 'store'])->name('school.academic-years.store')->middleware('permission:school:academic_year:create');
Route::get('academic-years/{id}', [SchoolAcademicYearController::class, 'show'])->name('school.academic-years.show')->middleware('permission:school:academic_year:view');
Route::put('academic-years/{id}', [SchoolAcademicYearController::class, 'update'])->name('school.academic-years.update')->middleware('permission:school:academic_year:edit');
Route::delete('academic-years/{id}', [SchoolAcademicYearController::class, 'destroy'])->name('school.academic-years.destroy')->middleware('permission:school:academic_year:delete');
Route::post('academic-years/{id}/promote', [SchoolAcademicYearController::class, 'promote'])->whereNumber('id')->name('school.academic-years.promote')->middleware('permission:school:student:promote');

// --- Classes -----------------------------------------------------------------
Route::get('classes', [SchoolClassController::class, 'index'])->name('school.classes.index')->middleware('permission:school:class:view');
Route::post('classes', [SchoolClassController::class, 'store'])->name('school.classes.store')->middleware('permission:school:class:create');
Route::get('classes/{id}', [SchoolClassController::class, 'show'])->name('school.classes.show')->middleware('permission:school:class:view');
Route::put('classes/{id}', [SchoolClassController::class, 'update'])->name('school.classes.update')->middleware('permission:school:class:edit');
Route::delete('classes/{id}', [SchoolClassController::class, 'destroy'])->name('school.classes.destroy')->middleware('permission:school:class:delete');

// --- Sections + roster -------------------------------------------------------
Route::get('sections', [SchoolSectionController::class, 'index'])->name('school.sections.index')->middleware('permission:school:section:view');
Route::post('sections', [SchoolSectionController::class, 'store'])->name('school.sections.store')->middleware('permission:school:section:create');
Route::get('sections/{id}/roster', [SchoolSectionController::class, 'roster'])->name('school.sections.roster')->whereNumber('id')->middleware('permission:school:section:view');
Route::get('sections/{id}', [SchoolSectionController::class, 'show'])->name('school.sections.show')->middleware('permission:school:section:view');
Route::put('sections/{id}', [SchoolSectionController::class, 'update'])->name('school.sections.update')->middleware('permission:school:section:edit');
Route::delete('sections/{id}', [SchoolSectionController::class, 'destroy'])->name('school.sections.destroy')->middleware('permission:school:section:delete');

// --- Subjects ----------------------------------------------------------------
Route::get('subjects', [SchoolSubjectController::class, 'index'])->name('school.subjects.index')->middleware('permission:school:subject:view');
Route::post('subjects', [SchoolSubjectController::class, 'store'])->name('school.subjects.store')->middleware('permission:school:subject:create');
Route::get('subjects/{id}', [SchoolSubjectController::class, 'show'])->name('school.subjects.show')->middleware('permission:school:subject:view');
Route::put('subjects/{id}', [SchoolSubjectController::class, 'update'])->name('school.subjects.update')->middleware('permission:school:subject:edit');
Route::delete('subjects/{id}', [SchoolSubjectController::class, 'destroy'])->name('school.subjects.destroy')->middleware('permission:school:subject:delete');

// --- Section subjects --------------------------------------------------------
Route::get('section-subjects', [SchoolSectionSubjectController::class, 'index'])->name('school.section-subjects.index')->middleware('permission:school:section_subject:view');
Route::post('section-subjects', [SchoolSectionSubjectController::class, 'store'])->name('school.section-subjects.store')->middleware('permission:school:section_subject:create');
Route::get('section-subjects/{id}', [SchoolSectionSubjectController::class, 'show'])->name('school.section-subjects.show')->middleware('permission:school:section_subject:view');
Route::put('section-subjects/{id}', [SchoolSectionSubjectController::class, 'update'])->name('school.section-subjects.update')->middleware('permission:school:section_subject:edit');
Route::delete('section-subjects/{id}', [SchoolSectionSubjectController::class, 'destroy'])->name('school.section-subjects.destroy')->middleware('permission:school:section_subject:delete');

// --- Students + enrollment ---------------------------------------------------
Route::get('students', [SchoolStudentController::class, 'index'])->name('school.students.index')->middleware('permission:school:student:view');
Route::post('students', [SchoolStudentController::class, 'store'])->name('school.students.store')->middleware('permission:school:student:create');
Route::post('students/{id}/enroll', [SchoolStudentController::class, 'enroll'])->name('school.students.enroll')->whereNumber('id')->middleware('permission:school:student:enroll');
Route::get('students/{id}/enrollments', [SchoolStudentController::class, 'enrollments'])->name('school.students.enrollments')->whereNumber('id')->middleware('permission:school:student:view');
Route::get('students/{id}', [SchoolStudentController::class, 'show'])->name('school.students.show')->middleware('permission:school:student:view');
Route::put('students/{id}', [SchoolStudentController::class, 'update'])->name('school.students.update')->middleware('permission:school:student:edit');
Route::delete('students/{id}', [SchoolStudentController::class, 'destroy'])->name('school.students.destroy')->middleware('permission:school:student:delete');

// --- Attendance --------------------------------------------------------------
Route::get('attendance', [SchoolAttendanceController::class, 'index'])->name('school.attendance.index')->middleware('permission:school:attendance:view');
Route::post('attendance', [SchoolAttendanceController::class, 'store'])->name('school.attendance.store')->middleware('permission:school:attendance:record');
Route::post('attendance/bulk', [SchoolAttendanceController::class, 'bulk'])->name('school.attendance.bulk')->middleware('permission:school:attendance:bulk_mark');

// --- Attendance settings + holidays ------------------------------------------
Route::get('attendance-settings', [SchoolAttendanceSettingController::class, 'show'])->name('school.attendance-settings.show')->middleware('permission:school:attendance_settings:view');
Route::put('attendance-settings', [SchoolAttendanceSettingController::class, 'update'])->name('school.attendance-settings.update')->middleware('permission:school:attendance_settings:edit');

Route::get('holidays', [SchoolHolidayController::class, 'index'])->name('school.holidays.index')->middleware('permission:school:holiday:view');
Route::post('holidays', [SchoolHolidayController::class, 'store'])->name('school.holidays.store')->middleware('permission:school:holiday:create');
Route::get('holidays/{id}', [SchoolHolidayController::class, 'show'])->whereNumber('id')->name('school.holidays.show')->middleware('permission:school:holiday:view');
Route::put('holidays/{id}', [SchoolHolidayController::class, 'update'])->whereNumber('id')->name('school.holidays.update')->middleware('permission:school:holiday:edit');
Route::delete('holidays/{id}', [SchoolHolidayController::class, 'destroy'])->whereNumber('id')->name('school.holidays.destroy')->middleware('permission:school:holiday:delete');

// --- Attendance leave requests ------------------------------------------------
Route::get('attendance-leave-requests', [SchoolAttendanceLeaveController::class, 'index'])->name('school.attendance-leave-requests.index')->middleware('permission:school:attendance_leave:view');
Route::post('attendance-leave-requests', [SchoolAttendanceLeaveController::class, 'store'])->name('school.attendance-leave-requests.store')->middleware('permission:school:attendance_leave:create');
Route::post('attendance-leave-requests/{id}/decide', [SchoolAttendanceLeaveController::class, 'decide'])->whereNumber('id')->name('school.attendance-leave-requests.decide')->middleware('permission:school:attendance_leave:decide');

// --- Examinations ------------------------------------------------------------
Route::get('examinations', [SchoolExaminationController::class, 'index'])->name('school.examinations.index')->middleware('permission:school:examination:view');
Route::post('examinations', [SchoolExaminationController::class, 'store'])->name('school.examinations.store')->middleware('permission:school:examination:create');
Route::get('examinations/{id}', [SchoolExaminationController::class, 'show'])->name('school.examinations.show')->middleware('permission:school:examination:view');
Route::put('examinations/{id}', [SchoolExaminationController::class, 'update'])->name('school.examinations.update')->middleware('permission:school:examination:edit');
Route::delete('examinations/{id}', [SchoolExaminationController::class, 'destroy'])->name('school.examinations.destroy')->middleware('permission:school:examination:delete');
Route::get('examinations/{id}/report-cards', [SchoolReportCardController::class, 'forExamination'])->whereNumber('id')->name('school.examinations.report-cards')->middleware('permission:school:exam_result:view');

// --- Grading schemes ---------------------------------------------------------
Route::get('grading-schemes', [SchoolGradingSchemeController::class, 'index'])->name('school.grading-schemes.index')->middleware('permission:school:grading_scheme:view');
Route::post('grading-schemes', [SchoolGradingSchemeController::class, 'store'])->name('school.grading-schemes.store')->middleware('permission:school:grading_scheme:create');
Route::get('grading-schemes/{id}', [SchoolGradingSchemeController::class, 'show'])->whereNumber('id')->name('school.grading-schemes.show')->middleware('permission:school:grading_scheme:view');
Route::put('grading-schemes/{id}', [SchoolGradingSchemeController::class, 'update'])->whereNumber('id')->name('school.grading-schemes.update')->middleware('permission:school:grading_scheme:edit');
Route::delete('grading-schemes/{id}', [SchoolGradingSchemeController::class, 'destroy'])->whereNumber('id')->name('school.grading-schemes.destroy')->middleware('permission:school:grading_scheme:delete');

// --- Exam subjects -----------------------------------------------------------
Route::get('exam-subjects', [SchoolExamSubjectController::class, 'index'])->name('school.exam-subjects.index')->middleware('permission:school:exam_subject:view');
Route::post('exam-subjects', [SchoolExamSubjectController::class, 'store'])->name('school.exam-subjects.store')->middleware('permission:school:exam_subject:create');
Route::get('exam-subjects/{id}', [SchoolExamSubjectController::class, 'show'])->name('school.exam-subjects.show')->middleware('permission:school:exam_subject:view');
Route::put('exam-subjects/{id}', [SchoolExamSubjectController::class, 'update'])->name('school.exam-subjects.update')->middleware('permission:school:exam_subject:edit');
Route::delete('exam-subjects/{id}', [SchoolExamSubjectController::class, 'destroy'])->name('school.exam-subjects.destroy')->middleware('permission:school:exam_subject:delete');

// --- Exam marks + results ----------------------------------------------------
Route::get('exam-subjects/{id}/results', [SchoolExamMarkController::class, 'results'])->whereNumber('id')->name('school.exam-subjects.results')->middleware('permission:school:exam_mark:view');
Route::post('exam-subjects/{id}/marks', [SchoolExamMarkController::class, 'record'])->whereNumber('id')->name('school.exam-subjects.marks')->middleware('permission:school:exam_mark:record');

// --- Fees --------------------------------------------------------------------
Route::get('fee-heads', [SchoolFeeHeadController::class, 'index'])->name('school.fee-heads.index')->middleware('permission:school:fee_head:view');
Route::post('fee-heads', [SchoolFeeHeadController::class, 'store'])->name('school.fee-heads.store')->middleware('permission:school:fee_head:create');
Route::get('fee-heads/{id}', [SchoolFeeHeadController::class, 'show'])->whereNumber('id')->name('school.fee-heads.show')->middleware('permission:school:fee_head:view');
Route::put('fee-heads/{id}', [SchoolFeeHeadController::class, 'update'])->whereNumber('id')->name('school.fee-heads.update')->middleware('permission:school:fee_head:edit');
Route::delete('fee-heads/{id}', [SchoolFeeHeadController::class, 'destroy'])->whereNumber('id')->name('school.fee-heads.destroy')->middleware('permission:school:fee_head:delete');

Route::get('fee-structures', [SchoolFeeStructureController::class, 'index'])->name('school.fee-structures.index')->middleware('permission:school:fee_structure:view');
Route::post('fee-structures', [SchoolFeeStructureController::class, 'store'])->name('school.fee-structures.store')->middleware('permission:school:fee_structure:create');
Route::get('fee-structures/{id}', [SchoolFeeStructureController::class, 'show'])->whereNumber('id')->name('school.fee-structures.show')->middleware('permission:school:fee_structure:view');
Route::delete('fee-structures/{id}', [SchoolFeeStructureController::class, 'destroy'])->whereNumber('id')->name('school.fee-structures.destroy')->middleware('permission:school:fee_structure:delete');

Route::get('fee-invoices', [SchoolFeeInvoiceController::class, 'index'])->name('school.fee-invoices.index')->middleware('permission:school:fee_invoice:view');
Route::post('fee-invoices', [SchoolFeeInvoiceController::class, 'store'])->name('school.fee-invoices.store')->middleware('permission:school:fee_invoice:create');
Route::get('fee-invoices/{id}', [SchoolFeeInvoiceController::class, 'show'])->whereNumber('id')->name('school.fee-invoices.show')->middleware('permission:school:fee_invoice:view');
Route::post('fee-invoices/{id}/receipts', [SchoolFeeInvoiceController::class, 'recordReceipt'])->whereNumber('id')->name('school.fee-invoices.receipts')->middleware('permission:school:fee_invoice:record_payment');
Route::post('fee-invoices/{id}/cancel', [SchoolFeeInvoiceController::class, 'cancel'])->whereNumber('id')->name('school.fee-invoices.cancel')->middleware('permission:school:fee_invoice:cancel');

// --- Timetable ---------------------------------------------------------------
Route::get('timetable', [SchoolTimetableController::class, 'index'])->name('school.timetable.index')->middleware('permission:school:timetable:view');
Route::post('timetable', [SchoolTimetableController::class, 'store'])->name('school.timetable.store')->middleware('permission:school:timetable:create');
Route::get('timetable/{id}', [SchoolTimetableController::class, 'show'])->whereNumber('id')->name('school.timetable.show')->middleware('permission:school:timetable:view');
Route::put('timetable/{id}', [SchoolTimetableController::class, 'update'])->whereNumber('id')->name('school.timetable.update')->middleware('permission:school:timetable:edit');
Route::delete('timetable/{id}', [SchoolTimetableController::class, 'destroy'])->whereNumber('id')->name('school.timetable.destroy')->middleware('permission:school:timetable:delete');

// --- Transport ---------------------------------------------------------------
Route::get('transport-routes', [SchoolTransportRouteController::class, 'index'])->name('school.transport-routes.index')->middleware('permission:school:transport:view');
Route::post('transport-routes', [SchoolTransportRouteController::class, 'store'])->name('school.transport-routes.store')->middleware('permission:school:transport:create');
Route::get('transport-routes/{id}', [SchoolTransportRouteController::class, 'show'])->whereNumber('id')->name('school.transport-routes.show')->middleware('permission:school:transport:view');
Route::put('transport-routes/{id}', [SchoolTransportRouteController::class, 'update'])->whereNumber('id')->name('school.transport-routes.update')->middleware('permission:school:transport:edit');
Route::delete('transport-routes/{id}', [SchoolTransportRouteController::class, 'destroy'])->whereNumber('id')->name('school.transport-routes.destroy')->middleware('permission:school:transport:delete');

Route::get('transport-stops', [SchoolTransportStopController::class, 'index'])->name('school.transport-stops.index')->middleware('permission:school:transport:view');
Route::post('transport-stops', [SchoolTransportStopController::class, 'store'])->name('school.transport-stops.store')->middleware('permission:school:transport:create');
Route::get('transport-stops/{id}', [SchoolTransportStopController::class, 'show'])->whereNumber('id')->name('school.transport-stops.show')->middleware('permission:school:transport:view');
Route::put('transport-stops/{id}', [SchoolTransportStopController::class, 'update'])->whereNumber('id')->name('school.transport-stops.update')->middleware('permission:school:transport:edit');
Route::delete('transport-stops/{id}', [SchoolTransportStopController::class, 'destroy'])->whereNumber('id')->name('school.transport-stops.destroy')->middleware('permission:school:transport:delete');

Route::get('transport-assignments', [SchoolTransportAssignmentController::class, 'index'])->name('school.transport-assignments.index')->middleware('permission:school:transport:view');
Route::post('transport-assignments', [SchoolTransportAssignmentController::class, 'store'])->name('school.transport-assignments.store')->middleware('permission:school:transport:assign');
Route::delete('transport-assignments/{id}', [SchoolTransportAssignmentController::class, 'destroy'])->whereNumber('id')->name('school.transport-assignments.destroy')->middleware('permission:school:transport:assign');

// --- Hostel ------------------------------------------------------------------
Route::get('hostels', [SchoolHostelController::class, 'index'])->name('school.hostels.index')->middleware('permission:school:hostel:view');
Route::post('hostels', [SchoolHostelController::class, 'store'])->name('school.hostels.store')->middleware('permission:school:hostel:create');
Route::get('hostels/{id}', [SchoolHostelController::class, 'show'])->whereNumber('id')->name('school.hostels.show')->middleware('permission:school:hostel:view');
Route::put('hostels/{id}', [SchoolHostelController::class, 'update'])->whereNumber('id')->name('school.hostels.update')->middleware('permission:school:hostel:edit');
Route::delete('hostels/{id}', [SchoolHostelController::class, 'destroy'])->whereNumber('id')->name('school.hostels.destroy')->middleware('permission:school:hostel:delete');

Route::get('hostel-rooms', [SchoolHostelRoomController::class, 'index'])->name('school.hostel-rooms.index')->middleware('permission:school:hostel:view');
Route::post('hostel-rooms', [SchoolHostelRoomController::class, 'store'])->name('school.hostel-rooms.store')->middleware('permission:school:hostel:create');
Route::get('hostel-rooms/{id}', [SchoolHostelRoomController::class, 'show'])->whereNumber('id')->name('school.hostel-rooms.show')->middleware('permission:school:hostel:view');
Route::put('hostel-rooms/{id}', [SchoolHostelRoomController::class, 'update'])->whereNumber('id')->name('school.hostel-rooms.update')->middleware('permission:school:hostel:edit');
Route::delete('hostel-rooms/{id}', [SchoolHostelRoomController::class, 'destroy'])->whereNumber('id')->name('school.hostel-rooms.destroy')->middleware('permission:school:hostel:delete');

Route::get('hostel-allocations', [SchoolHostelAllocationController::class, 'index'])->name('school.hostel-allocations.index')->middleware('permission:school:hostel:view');
Route::post('hostel-allocations', [SchoolHostelAllocationController::class, 'store'])->name('school.hostel-allocations.store')->middleware('permission:school:hostel:allocate');
Route::post('hostel-allocations/{id}/vacate', [SchoolHostelAllocationController::class, 'vacate'])->whereNumber('id')->name('school.hostel-allocations.vacate')->middleware('permission:school:hostel:allocate');

// --- Admissions funnel -------------------------------------------------------
Route::get('admission-enquiries', [SchoolAdmissionEnquiryController::class, 'index'])->name('school.admission-enquiries.index')->middleware('permission:school:admission:view');
Route::post('admission-enquiries', [SchoolAdmissionEnquiryController::class, 'store'])->name('school.admission-enquiries.store')->middleware('permission:school:admission:create');
Route::get('admission-enquiries/{id}', [SchoolAdmissionEnquiryController::class, 'show'])->whereNumber('id')->name('school.admission-enquiries.show')->middleware('permission:school:admission:view');
Route::put('admission-enquiries/{id}', [SchoolAdmissionEnquiryController::class, 'update'])->whereNumber('id')->name('school.admission-enquiries.update')->middleware('permission:school:admission:edit');
Route::delete('admission-enquiries/{id}', [SchoolAdmissionEnquiryController::class, 'destroy'])->whereNumber('id')->name('school.admission-enquiries.destroy')->middleware('permission:school:admission:delete');

Route::get('admission-applications', [SchoolAdmissionApplicationController::class, 'index'])->name('school.admission-applications.index')->middleware('permission:school:admission:view');
Route::post('admission-applications', [SchoolAdmissionApplicationController::class, 'store'])->name('school.admission-applications.store')->middleware('permission:school:admission:create');
Route::get('admission-applications/{id}', [SchoolAdmissionApplicationController::class, 'show'])->whereNumber('id')->name('school.admission-applications.show')->middleware('permission:school:admission:view');
Route::put('admission-applications/{id}', [SchoolAdmissionApplicationController::class, 'update'])->whereNumber('id')->name('school.admission-applications.update')->middleware('permission:school:admission:edit');
Route::delete('admission-applications/{id}', [SchoolAdmissionApplicationController::class, 'destroy'])->whereNumber('id')->name('school.admission-applications.destroy')->middleware('permission:school:admission:delete');
