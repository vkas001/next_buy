<?php

declare(strict_types=1);

use Ibiz\Modules\Website\Http\Controllers\WebsiteCategoryController;
use Ibiz\Modules\Website\Http\Controllers\WebsiteContactSubmissionController;
use Ibiz\Modules\Website\Http\Controllers\WebsiteDashboardController;
use Ibiz\Modules\Website\Http\Controllers\WebsitePostController;
use Ibiz\Modules\Website\Http\Controllers\WebsiteProjectController;
use Ibiz\Modules\Website\Http\Controllers\WebsiteSettingController;
use Ibiz\Modules\Website\Http\Controllers\WebsiteTagController;
use Ibiz\Modules\Website\Http\Controllers\WebsiteTestimonialController;
use Illuminate\Support\Facades\Route;

/*
| Website module — company-realm management routes.
|
| Registered by ModuleServiceProvider::registerRoutes() under
| throttle:tenant-api, initialize.tenancy.by.header, auth:api,
| ensure.token.tenant.matches, resolve.tenant.scope, module.enabled:website
| with prefix api/company/website, so the full path is
| api/company/website/<resource>. resolve.tenant.scope activates the active
| company connection, so every CompanyScoped website model reads and writes
| the company database the active scope points at. Permissions mirror §6;
| public routes (routes/public.php) never rely on these permissions.
*/

// Dashboard aggregate — counts + recent rows in one request. Gated by the
// same permission as the dashboard app; per-metric permissions are enforced
// inside the controller.
Route::get('dashboard', [WebsiteDashboardController::class, 'index'])
    ->name('website.dashboard')
    ->middleware('permission:website_post:view');

Route::get('settings', [WebsiteSettingController::class, 'show'])
    ->name('website.settings.show')
    ->middleware('permission:website_settings:view');

Route::put('settings', [WebsiteSettingController::class, 'update'])
    ->name('website.settings.update')
    ->middleware('permission:website_settings:edit');

// Categories (blog + project).
Route::get('categories', [WebsiteCategoryController::class, 'index'])
    ->name('website.categories.index')
    ->middleware('permission:website_category:view');

Route::get('categories/{id}', [WebsiteCategoryController::class, 'show'])
    ->name('website.categories.show')
    ->middleware('permission:website_category:view');

Route::post('categories', [WebsiteCategoryController::class, 'store'])
    ->name('website.categories.store')
    ->middleware('permission:website_category:create');

Route::put('categories/{id}', [WebsiteCategoryController::class, 'update'])
    ->name('website.categories.update')
    ->middleware('permission:website_category:edit');

Route::delete('categories/{id}', [WebsiteCategoryController::class, 'destroy'])
    ->name('website.categories.destroy')
    ->middleware('permission:website_category:delete');

// Tags.
Route::get('tags', [WebsiteTagController::class, 'index'])
    ->name('website.tags.index')
    ->middleware('permission:website_tag:view');

Route::get('tags/{id}', [WebsiteTagController::class, 'show'])
    ->name('website.tags.show')
    ->middleware('permission:website_tag:view');

Route::post('tags', [WebsiteTagController::class, 'store'])
    ->name('website.tags.store')
    ->middleware('permission:website_tag:create');

Route::put('tags/{id}', [WebsiteTagController::class, 'update'])
    ->name('website.tags.update')
    ->middleware('permission:website_tag:edit');

Route::delete('tags/{id}', [WebsiteTagController::class, 'destroy'])
    ->name('website.tags.destroy')
    ->middleware('permission:website_tag:delete');

// Blog posts.
Route::get('posts', [WebsitePostController::class, 'index'])
    ->name('website.posts.index')
    ->middleware('permission:website_post:view');

Route::get('posts/{id}', [WebsitePostController::class, 'show'])
    ->name('website.posts.show')
    ->middleware('permission:website_post:view');

Route::post('posts', [WebsitePostController::class, 'store'])
    ->name('website.posts.store')
    ->middleware('permission:website_post:create');

Route::put('posts/{id}', [WebsitePostController::class, 'update'])
    ->name('website.posts.update')
    ->middleware('permission:website_post:edit');

Route::delete('posts/{id}', [WebsitePostController::class, 'destroy'])
    ->name('website.posts.destroy')
    ->middleware('permission:website_post:delete');

Route::post('posts/{id}/publish', [WebsitePostController::class, 'publish'])
    ->name('website.posts.publish')
    ->middleware('permission:website_post:publish');

Route::post('posts/{id}/unpublish', [WebsitePostController::class, 'unpublish'])
    ->name('website.posts.unpublish')
    ->middleware('permission:website_post:publish');

Route::post('posts/{id}/restore', [WebsitePostController::class, 'restore'])
    ->name('website.posts.restore')
    ->middleware('permission:website_post:edit');

// Portfolio projects.
Route::get('projects', [WebsiteProjectController::class, 'index'])
    ->name('website.projects.index')
    ->middleware('permission:website_project:view');

Route::get('projects/{id}', [WebsiteProjectController::class, 'show'])
    ->name('website.projects.show')
    ->middleware('permission:website_project:view');

Route::post('projects', [WebsiteProjectController::class, 'store'])
    ->name('website.projects.store')
    ->middleware('permission:website_project:create');

Route::put('projects/{id}', [WebsiteProjectController::class, 'update'])
    ->name('website.projects.update')
    ->middleware('permission:website_project:edit');

Route::delete('projects/{id}', [WebsiteProjectController::class, 'destroy'])
    ->name('website.projects.destroy')
    ->middleware('permission:website_project:delete');

Route::post('projects/{id}/publish', [WebsiteProjectController::class, 'publish'])
    ->name('website.projects.publish')
    ->middleware('permission:website_project:publish');

Route::post('projects/{id}/unpublish', [WebsiteProjectController::class, 'unpublish'])
    ->name('website.projects.unpublish')
    ->middleware('permission:website_project:publish');

Route::post('projects/{id}/restore', [WebsiteProjectController::class, 'restore'])
    ->name('website.projects.restore')
    ->middleware('permission:website_project:edit');

// Testimonials.
Route::get('testimonials', [WebsiteTestimonialController::class, 'index'])
    ->name('website.testimonials.index')
    ->middleware('permission:website_testimonial:view');

Route::get('testimonials/{id}', [WebsiteTestimonialController::class, 'show'])
    ->name('website.testimonials.show')
    ->middleware('permission:website_testimonial:view');

Route::post('testimonials', [WebsiteTestimonialController::class, 'store'])
    ->name('website.testimonials.store')
    ->middleware('permission:website_testimonial:create');

Route::put('testimonials/{id}', [WebsiteTestimonialController::class, 'update'])
    ->name('website.testimonials.update')
    ->middleware('permission:website_testimonial:edit');

Route::delete('testimonials/{id}', [WebsiteTestimonialController::class, 'destroy'])
    ->name('website.testimonials.destroy')
    ->middleware('permission:website_testimonial:delete');

Route::post('testimonials/{id}/publish', [WebsiteTestimonialController::class, 'publish'])
    ->name('website.testimonials.publish')
    ->middleware('permission:website_testimonial:publish');

Route::post('testimonials/{id}/unpublish', [WebsiteTestimonialController::class, 'unpublish'])
    ->name('website.testimonials.unpublish')
    ->middleware('permission:website_testimonial:publish');

Route::post('testimonials/{id}/restore', [WebsiteTestimonialController::class, 'restore'])
    ->name('website.testimonials.restore')
    ->middleware('permission:website_testimonial:edit');

// Contact submissions inbox.
Route::get('contact-submissions', [WebsiteContactSubmissionController::class, 'index'])
    ->name('website.contact-submissions.index')
    ->middleware('permission:website_contact_submission:view');

Route::get('contact-submissions/{id}', [WebsiteContactSubmissionController::class, 'show'])
    ->name('website.contact-submissions.show')
    ->middleware('permission:website_contact_submission:view');

Route::put('contact-submissions/{id}/status', [WebsiteContactSubmissionController::class, 'updateStatus'])
    ->name('website.contact-submissions.status')
    ->middleware('permission:website_contact_submission:edit');

Route::post('contact-submissions/{id}/notes', [WebsiteContactSubmissionController::class, 'addNote'])
    ->name('website.contact-submissions.notes')
    ->middleware('permission:website_contact_submission:edit');
