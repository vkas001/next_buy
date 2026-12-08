<?php

declare(strict_types=1);

use Ibiz\Modules\Website\Http\Controllers\Public\PublicCategoryController;
use Ibiz\Modules\Website\Http\Controllers\Public\PublicContactSubmissionController;
use Ibiz\Modules\Website\Http\Controllers\Public\PublicPostController;
use Ibiz\Modules\Website\Http\Controllers\Public\PublicProjectController;
use Ibiz\Modules\Website\Http\Controllers\Public\PublicTestimonialController;
use Ibiz\Modules\Website\Http\Controllers\PublicWebsiteController;
use Illuminate\Support\Facades\Route;

/*
| Website module — public routes.
|
| Registered by WebsiteServiceProvider::registerPublicRoutes() under
| throttle:public-website and ResolvePublicWebsite, with prefix
| api/public/website. There is deliberately NO auth:api and NO
| module.enabled:website here: a public website visitor has no Passport
| token, and module.enabled requires a tenant context that would abort 403
| with an enumeration-friendly message. ResolvePublicWebsite performs the
| dedicated host -> central company_domains -> tenant + company resolution,
| activates that company connection, and returns a neutral 404 when the host
| is unknown/unbound or the module is not enabled for that company.
|
| The contact-submit route carries an additional strict throttle limiter
| (public-website-contact) on top of the group limiter.
*/

Route::get('context', [PublicWebsiteController::class, 'context'])
    ->name('website.public.context');

Route::get('settings', [PublicWebsiteController::class, 'settings'])
    ->name('website.public.settings');

// Blog.
Route::get('posts', [PublicPostController::class, 'index'])
    ->name('website.public.posts.index');

Route::get('posts/featured', [PublicPostController::class, 'featured'])
    ->name('website.public.posts.featured');

Route::get('posts/{slug}', [PublicPostController::class, 'show'])
    ->name('website.public.posts.show');

Route::get('categories', [PublicCategoryController::class, 'index'])
    ->name('website.public.categories.index');

// Portfolio.
Route::get('projects', [PublicProjectController::class, 'index'])
    ->name('website.public.projects.index');

Route::get('projects/featured', [PublicProjectController::class, 'featured'])
    ->name('website.public.projects.featured');

Route::get('projects/{slug}', [PublicProjectController::class, 'show'])
    ->name('website.public.projects.show');

// Testimonials.
Route::get('testimonials', [PublicTestimonialController::class, 'index'])
    ->name('website.public.testimonials.index');

Route::get('testimonials/featured', [PublicTestimonialController::class, 'featured'])
    ->name('website.public.testimonials.featured');

// Contact.
Route::post('contact-submissions', [PublicContactSubmissionController::class, 'store'])
    ->name('website.public.contact-submissions.store')
    ->middleware('throttle:public-website-contact');
