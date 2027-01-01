<?php

use App\Http\Controllers\Admin\AcademicTermController as AdminAcademicTermController;
use App\Http\Controllers\Admin\CategoryController as AdminCategoryController;
use App\Http\Controllers\Admin\CommentController as AdminCommentController;
use App\Http\Controllers\Admin\ContactMessageController as AdminContactMessageController;
use App\Http\Controllers\Admin\CourseCategoryController as AdminCourseCategoryController;
use App\Http\Controllers\Admin\CourseChangeRequestController as AdminCourseChangeRequestController;
use App\Http\Controllers\Admin\CourseController as AdminCourseController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\FeedbackController as AdminFeedbackController;
use App\Http\Controllers\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\Admin\PostController as AdminPostController;
use App\Http\Controllers\Admin\PostViewController as AdminPostViewController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Admin\ViewAsController as AdminViewAsController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\Course\AcademicTermController;
use App\Http\Controllers\Course\CertificateController;
use App\Http\Controllers\Course\ClassroomController;
use App\Http\Controllers\Course\ClassScheduleController;
use App\Http\Controllers\Course\CourseCatalogController;
use App\Http\Controllers\Course\CourseCheckoutController;
use App\Http\Controllers\Course\CourseFeedbackController;
use App\Http\Controllers\Course\CourseQuestionController;
use App\Http\Controllers\Course\CourseReviewController;
use App\Http\Controllers\Course\EnrollmentController;
use App\Http\Controllers\Course\InstructorActivityController;
use App\Http\Controllers\Course\InstructorActivityMarksController;
use App\Http\Controllers\Course\InstructorAttendanceController;
use App\Http\Controllers\Course\InstructorCmsSheetController;
use App\Http\Controllers\Course\InstructorCourseChangeController;
use App\Http\Controllers\Course\InstructorCourseController;
use App\Http\Controllers\Course\InstructorCourseUpdateController;
use App\Http\Controllers\Course\InstructorFeedbackController;
use App\Http\Controllers\Course\InstructorMarksSheetController;
use App\Http\Controllers\Course\InstructorPromoCodeController;
use App\Http\Controllers\Course\InstructorQuizController;
use App\Http\Controllers\Course\InstructorQuizQuestionController;
use App\Http\Controllers\Course\InstructorResultsController;
use App\Http\Controllers\Course\InstructorRosterController;
use App\Http\Controllers\Course\InstructorSamplePapersController;
use App\Http\Controllers\Course\InstructorScheduleController;
use App\Http\Controllers\Course\InstructorStudentsController;
use App\Http\Controllers\Course\InstructorSyllabusController;
use App\Http\Controllers\Course\LectureProgressController;
use App\Http\Controllers\Course\MaterialDownloadController;
use App\Http\Controllers\Course\SectionDownloadController;
use App\Http\Controllers\Course\StudentActivityController;
use App\Http\Controllers\Course\StudentAttendanceController;
use App\Http\Controllers\Course\StudentMarksController;
use App\Http\Controllers\Course\StudentQuizController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Posts\CommentController;
use App\Http\Controllers\Posts\LikedPostsController;
use App\Http\Controllers\Posts\MyPostsController;
use App\Http\Controllers\Posts\PostAccessController;
use App\Http\Controllers\Posts\PostChangesController;
use App\Http\Controllers\Posts\PostController;
use App\Http\Controllers\Posts\PostEditorController;
use App\Http\Controllers\Posts\PostImageUploadController;
use App\Http\Controllers\Posts\PostLikeController;
use App\Http\Controllers\Posts\PostPreviewController;
use App\Http\Controllers\Posts\PostShareClickController;
use App\Http\Controllers\Posts\PostShareController;
use App\Http\Controllers\Posts\PostShareLinkController;
use App\Http\Controllers\Posts\ShareLinkAccessController;
use App\Http\Controllers\Profile\PasswordController;
use App\Http\Controllers\Profile\ProfileController;
use App\Http\Controllers\Profile\ProfilePhotoController;
use App\Http\Controllers\Profile\SlugController;
use App\Http\Controllers\Profile\TeachingController;
use App\Http\Controllers\Profile\ThemeController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\UserBioController;
use App\Http\Middleware\DecodeEncodedFormFields;
use App\Models\Category;
use App\Models\Post;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('search', SearchController::class)->name('search');

Route::get('contact-us', [ContactController::class, 'create'])->name('contact');
Route::post('contact-us', [ContactController::class, 'store'])->middleware('throttle:contact-form')->name('contact.store');
Route::view('privacy-policy', 'pages.privacy')->name('privacy');
Route::view('terms-and-conditions', 'pages.terms')->name('terms');
Route::get('sitemap.xml', [SeoController::class, 'sitemap'])->name('sitemap');
Route::get('robots.txt', [SeoController::class, 'robots'])->name('robots');
Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');
Route::get('courses', [CourseCatalogController::class, 'index'])->name('courses.index');
Route::get('courses/{course}', [CourseCatalogController::class, 'show'])->name('courses.show');
Route::get('courses/{course}/promo', [CourseCheckoutController::class, 'quote'])->middleware('throttle:30,1')->name('courses.promo');

// Anyone can check a course certificate by its code, and download it.
Route::get('certificates', [CertificateController::class, 'lookup'])->middleware('throttle:30,1')->name('certificates.lookup');
Route::get('certificates/{code}', [CertificateController::class, 'show'])->middleware('throttle:60,1')->name('certificates.show');
Route::get('certificates/{code}/pdf', [CertificateController::class, 'download'])->middleware('throttle:30,1')->name('certificates.download');

// Course feedback for students without an account: the class link emails each a personal link (checked in the
// controller). The limits are per address, and a whole class may share one (campus Wi-Fi).
Route::controller(CourseFeedbackController::class)->where(['token' => '[A-Za-z0-9]{32}'])->group(function () {
    Route::get('feedback/{token}', 'showLink')->middleware('throttle:120,1')->name('feedback.show');
    Route::post('feedback/{token}', 'emailLink')->middleware('throttle:30,1')->name('feedback.email');
    Route::get('feedback/{token}/form', 'showPersonal')->middleware('throttle:120,1')->name('feedback.personal');
    Route::post('feedback/{token}/form', 'storePersonal')->middleware('throttle:60,1')->name('feedback.personal.store');
});

// Stripe's calls about card payments (signature checked in the controller; no CSRF token).
Route::post('stripe/webhook', StripeWebhookController::class)->name('stripe.webhook');
Route::get('courses/{course}/lectures/{lecture}/materials/{material}', MaterialDownloadController::class)
    ->scopeBindings()->middleware('throttle:60,1')->name('courses.materials.download');
Route::get('category/{category}', [CategoryController::class, 'show'])->name('categories.show')
    // Addresses of categories merged away in Nov 2026 lead to the category they became part of.
    ->missing(fn (Request $request) => isset(Category::MERGED_SLUGS[$request->route('category')])
        ? redirect()->route('categories.show', Category::MERGED_SLUGS[$request->route('category')], 301)
        : abort(404));
Route::get('users/{slug}/bio', [UserBioController::class, 'show'])->name('users.bio');
Route::get('users/{slug}/posts', [UserBioController::class, 'posts'])->name('users.posts');

Route::middleware('guest')->group(function () {
    Route::get('register', [RegisterController::class, 'create'])->name('register');
    Route::post('register', [RegisterController::class, 'store'])
        ->middleware('throttle:register')
        ->name('register.store');

    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store'])
        ->middleware('throttle:login')
        ->name('login.store');

    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:password-reset')
        ->name('password.email');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('reset-password', [NewPasswordController::class, 'store'])
        ->middleware('throttle:password-reset')
        ->name('password.store');
});

Route::middleware('auth')->group(function () {
    Route::post('logout', LogoutController::class)->name('logout');
    // An admin viewing the site as a member goes back to their own account.
    Route::post('view-as/stop', [AdminViewAsController::class, 'destroy'])->name('view-as.stop');

    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('notifications/feed', [NotificationController::class, 'feed'])->middleware('throttle:30,1')->name('notifications.feed');
    Route::get('notifications/{notification}/open', [NotificationController::class, 'open'])->whereUuid('notification')->name('notifications.open');
    Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');

    Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('profile/photo', [ProfilePhotoController::class, 'update'])->middleware('throttle:10,1')->name('profile.photo.update');
    Route::delete('profile/photo', [ProfilePhotoController::class, 'destroy'])->name('profile.photo.destroy');
    Route::get('profile/slug/check', [SlugController::class, 'check'])->middleware('throttle:60,1')->name('profile.slug.check');
    Route::put('profile/slug', [SlugController::class, 'update'])->middleware('throttle:10,1')->name('profile.slug.update');
    Route::put('profile/password', [PasswordController::class, 'update'])->middleware('throttle:6,1')->name('profile.password.update');
    Route::patch('profile/theme', ThemeController::class)->middleware('throttle:30,1')->name('profile.theme.update');
    Route::patch('profile/teaching', TeachingController::class)->middleware('throttle:30,1')->name('profile.teaching.update');

    Route::get('email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');
    Route::post('email/verification-notification', [EmailVerificationController::class, 'send'])
        ->middleware('throttle:6,1')
        ->name('verification.send');
});

Route::middleware(['auth', 'verified'])->group(function () {
    // Course reviews: students rate, the instructor replies, admins hide.
    Route::scopeBindings()->controller(CourseReviewController::class)->group(function () {
        Route::post('courses/{course}/reviews', 'store')->middleware('throttle:10,1')->name('courses.reviews.store');
        Route::delete('courses/{course}/review', 'destroy')->name('courses.reviews.destroy');
        Route::post('courses/{course}/reviews/{review}/reply', 'reply')->name('courses.reviews.reply');
        Route::post('courses/{course}/reviews/{review}/hide', 'hide')->name('courses.reviews.hide');
    });

    // Students: joining courses, "My learning" and the classroom.
    Route::post('courses/{course}/enroll', [EnrollmentController::class, 'store'])->middleware('throttle:10,1')->name('courses.enroll');
    Route::delete('courses/{course}/enrollment', [EnrollmentController::class, 'destroy'])->name('courses.leave');
    Route::controller(CourseCheckoutController::class)->group(function () {
        Route::post('courses/{course}/checkout', 'checkout')->middleware('throttle:10,1')->name('courses.checkout');
        Route::get('courses/{course}/checkout/success', 'success')->name('courses.checkout.success');
        Route::get('courses/{course}/checkout/cancel', 'cancel')->name('courses.checkout.cancel');
    });
    Route::get('my/learning', [ClassroomController::class, 'index'])->name('learning.index');
    Route::scopeBindings()->controller(StudentActivityController::class)->group(function () {
        Route::get('courses/{course}/classroom/activities/{activity}', 'show')->name('classroom.activities.show');
        Route::post('courses/{course}/classroom/activities/{activity}/submission', 'submit')->middleware('throttle:20,1')->name('classroom.activities.submit');
        Route::get('courses/{course}/classroom/activities/{activity}/attachment', 'attachment')->name('classroom.activities.attachment');
        Route::get('courses/{course}/classroom/activities/{activity}/submissions/{submission}/file', 'submissionFile')->name('classroom.activities.submission-file');
    });
    Route::scopeBindings()->controller(StudentQuizController::class)->group(function () {
        Route::get('courses/{course}/classroom/quizzes/{quiz}', 'show')->name('classroom.quizzes.show');
        Route::post('courses/{course}/classroom/quizzes/{quiz}/start', 'start')->middleware('throttle:20,1')->name('classroom.quizzes.start');
        Route::post('courses/{course}/classroom/quizzes/{quiz}/attempts/{attempt}', 'submit')->middleware('throttle:20,1')->name('classroom.quizzes.submit');
    });
    Route::scopeBindings()->controller(LectureProgressController::class)->group(function () {
        Route::post('courses/{course}/classroom/{lecture}/complete', 'store')->middleware('throttle:60,1')->name('classroom.lectures.complete');
        Route::delete('courses/{course}/classroom/{lecture}/complete', 'destroy')->middleware('throttle:60,1')->name('classroom.lectures.incomplete');
    });
    Route::scopeBindings()->controller(CourseQuestionController::class)->group(function () {
        Route::get('courses/{course}/classroom/questions', 'index')->name('classroom.questions.index');
        Route::post('courses/{course}/classroom/questions', 'store')->middleware('throttle:10,1')->name('classroom.questions.store');
        Route::get('courses/{course}/classroom/questions/{question}', 'show')->name('classroom.questions.show');
        Route::delete('courses/{course}/classroom/questions/{question}', 'destroy')->name('classroom.questions.destroy');
        Route::post('courses/{course}/classroom/questions/{question}/replies', 'reply')->middleware('throttle:20,1')->name('classroom.questions.reply');
        Route::delete('courses/{course}/classroom/questions/{question}/replies/{reply}', 'destroyReply')->name('classroom.questions.replies.destroy');
    });
    Route::get('courses/{course}/classroom/sections/{section}/files', SectionDownloadController::class)
        ->scopeBindings()->middleware('throttle:20,1')->name('classroom.sections.files');
    Route::get('courses/{course}/classroom/feedback', [CourseFeedbackController::class, 'show'])->name('classroom.feedback');
    Route::post('courses/{course}/classroom/feedback', [CourseFeedbackController::class, 'store'])->middleware('throttle:20,1')->name('classroom.feedback.store');
    Route::get('courses/{course}/classroom/schedule', ClassScheduleController::class)->name('classroom.schedule');
    Route::get('courses/{course}/classroom/attendance', StudentAttendanceController::class)->name('classroom.attendance');
    Route::get('courses/{course}/classroom/marks', [StudentMarksController::class, 'show'])->name('classroom.marks');
    Route::get('courses/{course}/classroom/marks/pdf', [StudentMarksController::class, 'pdf'])->middleware('throttle:30,1')->name('classroom.marks.pdf');
    Route::get('courses/{course}/classroom/{lecture?}', [ClassroomController::class, 'show'])->scopeBindings()->name('classroom.show');

    // Instructor studio: a member's own courses (member area > Teaching).
    Route::prefix('instructor')->name('instructor.')->group(function () {
        Route::get('courses', [InstructorCourseController::class, 'index'])->name('courses.index');
        Route::get('courses/create', [InstructorCourseController::class, 'create'])->name('courses.create');
        Route::post('courses', [InstructorCourseController::class, 'store'])->name('courses.store');
        Route::get('courses/{course}/edit', [InstructorCourseController::class, 'edit'])->name('courses.edit');
        Route::put('courses/{course}', [InstructorCourseController::class, 'update'])->name('courses.update');
        Route::post('courses/{course}/submit', [InstructorCourseController::class, 'submit'])->name('courses.submit');
        Route::post('courses/{course}/duplicate', [InstructorCourseController::class, 'duplicate'])->name('courses.duplicate');
        Route::delete('courses/{course}', [InstructorCourseController::class, 'destroy'])->name('courses.destroy');
        Route::scopeBindings()->controller(InstructorSyllabusController::class)->group(function () {
            Route::get('courses/{course}/syllabus', 'show')->name('courses.syllabus');
            Route::post('courses/{course}/sections', 'storeSection')->name('courses.sections.store');
            Route::put('courses/{course}/sections/{section}', 'updateSection')->name('courses.sections.update');
            Route::delete('courses/{course}/sections/{section}', 'destroySection')->name('courses.sections.destroy');
            Route::post('courses/{course}/sections/{section}/move', 'moveSection')->name('courses.sections.move');
            Route::post('courses/{course}/sections/{section}/lectures', 'storeLecture')->name('courses.lectures.store');
            Route::post('courses/{course}/lectures', 'storeCourseLecture')->name('courses.lectures.store-in-course');
            Route::post('courses/{course}/lectures/from-files', 'storeLecturesFromFiles')->name('courses.lectures.from-files');
            Route::put('courses/{course}/lectures/{lecture}', 'updateLecture')->name('courses.lectures.update');
            Route::delete('courses/{course}/lectures/{lecture}', 'destroyLecture')->name('courses.lectures.destroy');
            Route::post('courses/{course}/lectures/{lecture}/move', 'moveLecture')->name('courses.lectures.move');
            Route::post('courses/{course}/lectures/{lecture}/materials', 'storeMaterial')->name('courses.materials.store');
            Route::delete('courses/{course}/lectures/{lecture}/materials/{material}', 'destroyMaterial')->name('courses.materials.destroy');
        });
        Route::controller(InstructorFeedbackController::class)->group(function () {
            Route::get('courses/{course}/feedback', 'show')->name('courses.feedback');
            Route::post('courses/{course}/feedback/open', 'open')->middleware('throttle:10,1')->name('courses.feedback.open');
            Route::post('courses/{course}/feedback/close', 'close')->name('courses.feedback.close');
            Route::put('courses/{course}/feedback/settings', 'updateSettings')->name('courses.feedback.settings');
        });
        Route::scopeBindings()->controller(InstructorMarksSheetController::class)->group(function () {
            Route::get('courses/{course}/results/students/{rosterEntry}', 'show')->name('courses.results.student');
            Route::get('courses/{course}/results/students/{rosterEntry}/pdf', 'pdf')->name('courses.results.student.pdf');
            Route::post('courses/{course}/results/students/{rosterEntry}/email', 'email')->middleware('throttle:20,1')->name('courses.results.student.email');
            Route::post('courses/{course}/results/email-marks', 'emailAll')->middleware('throttle:6,1')->name('courses.results.email-marks');
            Route::delete('courses/{course}/results/email-marks', 'stopEmails')->name('courses.results.email-marks.stop');
        });

        Route::controller(InstructorCourseChangeController::class)->group(function () {
            Route::get('courses/{course}/changes', 'show')->name('courses.changes');
            Route::post('courses/{course}/changes', 'store')->middleware('throttle:10,1')->name('courses.changes.store');
            Route::delete('courses/{course}/changes', 'destroy')->name('courses.changes.destroy');
        });
        Route::resource('terms', AcademicTermController::class)->except(['show'])->parameters(['terms' => 'academicTerm']);
        Route::scopeBindings()->controller(AcademicTermController::class)->group(function () {
            Route::post('terms/{academicTerm}/events', 'storeEvent')->name('terms.events.store');
            Route::put('terms/{academicTerm}/events/{event}', 'updateEvent')->name('terms.events.update');
            Route::delete('terms/{academicTerm}/events/{event}', 'destroyEvent')->name('terms.events.destroy');
        });
        Route::scopeBindings()->controller(InstructorResultsController::class)->group(function () {
            Route::get('courses/{course}/results', 'show')->name('courses.results');
            Route::get('courses/{course}/results/export', 'export')->name('courses.results.export');
            Route::get('courses/{course}/results/cms', [InstructorCmsSheetController::class, 'show'])->name('courses.results.cms');
            Route::get('courses/{course}/results/cms/{format}', [InstructorCmsSheetController::class, 'download'])->whereIn('format', ['csv', 'xlsx'])->name('courses.results.cms.download');
            Route::post('courses/{course}/results/university-scheme', 'universityScheme')->name('courses.results.university-scheme');
            Route::put('courses/{course}/results/sessional', 'shareSessional')->name('courses.results.sessional');
            Route::put('courses/{course}/results/visibility', 'visibility')->name('courses.results.visibility');
            Route::post('courses/{course}/results/parts', 'store')->name('courses.results.store');
            Route::put('courses/{course}/results/parts/{assessment}', 'update')->name('courses.results.update');
            Route::delete('courses/{course}/results/parts/{assessment}', 'destroy')->name('courses.results.destroy');
            Route::get('courses/{course}/results/parts/{assessment}/marks', 'exam')->name('courses.results.exam');
            Route::put('courses/{course}/results/parts/{assessment}/marks', 'recordExam')->name('courses.results.exam.record');
        });
        Route::scopeBindings()->controller(InstructorAttendanceController::class)->group(function () {
            Route::get('courses/{course}/attendance', 'show')->name('courses.attendance');
            Route::get('courses/{course}/attendance/export', 'export')->name('courses.attendance.export');
            Route::post('courses/{course}/attendance/import', 'readImport')->name('courses.attendance.import.read');
            Route::get('courses/{course}/attendance/import', 'showImport')->name('courses.attendance.import');
            Route::put('courses/{course}/attendance/import', 'saveImport')->name('courses.attendance.import.save');
            Route::get('courses/{course}/attendance/students/{rosterEntry}', 'student')->name('courses.attendance.student');
            Route::put('courses/{course}/attendance/students/{rosterEntry}', 'recordStudent')->name('courses.attendance.student.record');
            Route::get('courses/{course}/attendance/classes/{classSession}', 'take')->name('courses.attendance.take');
            Route::put('courses/{course}/attendance/classes/{classSession}', 'record')->name('courses.attendance.record');
            Route::delete('courses/{course}/attendance/classes/{classSession}', 'clear')->name('courses.attendance.clear');
        });
        Route::scopeBindings()->controller(InstructorRosterController::class)->group(function () {
            Route::get('courses/{course}/roster', 'show')->name('courses.roster');
            Route::put('courses/{course}/roster/settings', 'updateSettings')->name('courses.roster.settings');
            Route::post('courses/{course}/roster/import', 'import')->name('courses.roster.import');
            Route::post('courses/{course}/roster', 'store')->name('courses.roster.store');
            Route::post('courses/{course}/roster/match', 'match')->name('courses.roster.match');
            Route::post('courses/{course}/roster/members', 'addMember')->middleware('throttle:20,1')->name('courses.roster.members');
            Route::put('courses/{course}/roster/{rosterEntry}', 'update')->name('courses.roster.update');
            Route::post('courses/{course}/roster/{rosterEntry}/drop', 'drop')->name('courses.roster.drop');
            Route::post('courses/{course}/roster/{rosterEntry}/restore', 'restore')->name('courses.roster.restore');
            Route::delete('courses/{course}/roster/{rosterEntry}', 'destroy')->name('courses.roster.destroy');
        });
        Route::scopeBindings()->controller(InstructorScheduleController::class)->group(function () {
            Route::get('courses/{course}/schedule', 'show')->name('courses.schedule');
            Route::put('courses/{course}/schedule/timetable', 'updateTimetable')->name('courses.schedule.timetable');
            Route::post('courses/{course}/schedule/classes', 'storeSession')->name('courses.schedule.sessions.store');
            Route::put('courses/{course}/schedule/classes/{classSession}', 'updateSession')->name('courses.schedule.sessions.update');
            Route::post('courses/{course}/schedule/classes/{classSession}/cancel', 'cancelSession')->name('courses.schedule.sessions.cancel');
            Route::post('courses/{course}/schedule/classes/{classSession}/restore', 'restoreSession')->name('courses.schedule.sessions.restore');
            Route::delete('courses/{course}/schedule/classes/{classSession}', 'destroySession')->name('courses.schedule.sessions.destroy');
        });
        Route::scopeBindings()->controller(InstructorCourseUpdateController::class)->group(function () {
            Route::get('courses/{course}/updates', 'index')->name('courses.updates.index');
            Route::post('courses/{course}/updates', 'store')->middleware('throttle:20,1')->name('courses.updates.store');
            Route::put('courses/{course}/updates/{update}', 'update')->name('courses.updates.update');
            Route::delete('courses/{course}/updates/{update}', 'destroy')->name('courses.updates.destroy');
        });
        Route::scopeBindings()->controller(InstructorStudentsController::class)->group(function () {
            Route::get('courses/{course}/students', 'index')->name('courses.students');
            Route::post('courses/{course}/students/{enrollment}/approve', 'approve')->name('courses.students.approve');
            Route::post('courses/{course}/students/{enrollment}/reject', 'reject')->name('courses.students.reject');
            Route::get('courses/{course}/students/{enrollment}/receipt', 'proof')->name('courses.students.proof');
            Route::post('courses/{course}/students/{enrollment}/completion', 'markCompleted')->name('courses.students.complete');
            Route::delete('courses/{course}/students/{enrollment}/completion', 'withdrawCompletion')->name('courses.students.withdraw');
            Route::post('courses/{course}/start', 'start')->name('courses.start');
            Route::post('courses/{course}/complete', 'complete')->name('courses.complete');
            Route::post('courses/{course}/cancel', 'cancel')->name('courses.cancel');
        });
        Route::scopeBindings()->controller(InstructorQuizController::class)->group(function () {
            Route::get('courses/{course}/quizzes', 'index')->name('courses.quizzes.index');
            Route::get('courses/{course}/quizzes/create', 'create')->name('courses.quizzes.create');
            Route::post('courses/{course}/quizzes', 'store')->name('courses.quizzes.store');
            Route::get('courses/{course}/quizzes/{quiz}/edit', 'edit')->name('courses.quizzes.edit');
            Route::put('courses/{course}/quizzes/{quiz}', 'update')->name('courses.quizzes.update');
            Route::delete('courses/{course}/quizzes/{quiz}', 'destroy')->name('courses.quizzes.destroy');
            Route::get('courses/{course}/quizzes/{quiz}/results', 'results')->name('courses.quizzes.results');
        });
        Route::scopeBindings()->controller(InstructorQuizQuestionController::class)->group(function () {
            Route::post('courses/{course}/quizzes/{quiz}/questions', 'store')->name('courses.quizzes.questions.store');
            Route::put('courses/{course}/quizzes/{quiz}/questions/{question}', 'update')->name('courses.quizzes.questions.update');
            Route::delete('courses/{course}/quizzes/{quiz}/questions/{question}', 'destroy')->name('courses.quizzes.questions.destroy');
            Route::post('courses/{course}/quizzes/{quiz}/questions/{question}/move', 'move')->name('courses.quizzes.questions.move');
        });
        Route::scopeBindings()->controller(InstructorPromoCodeController::class)->group(function () {
            Route::get('courses/{course}/promo-codes', 'index')->name('courses.promo-codes.index');
            Route::post('courses/{course}/promo-codes', 'store')->name('courses.promo-codes.store');
            Route::post('courses/{course}/promo-codes/{promoCode}/toggle', 'toggle')->name('courses.promo-codes.toggle');
            Route::delete('courses/{course}/promo-codes/{promoCode}', 'destroy')->name('courses.promo-codes.destroy');
        });
        Route::scopeBindings()->controller(InstructorActivityController::class)->group(function () {
            Route::get('courses/{course}/activities', 'index')->name('courses.activities.index');
            Route::get('courses/{course}/activities/create', 'create')->name('courses.activities.create');
            Route::post('courses/{course}/activities', 'store')->name('courses.activities.store');
            Route::get('courses/{course}/activities/{activity}/edit', 'edit')->name('courses.activities.edit');
            Route::put('courses/{course}/activities/{activity}', 'update')->name('courses.activities.update');
            Route::delete('courses/{course}/activities/{activity}', 'destroy')->name('courses.activities.destroy');
            Route::post('courses/{course}/activities/{activity}/move', 'move')->name('courses.activities.move');
            Route::get('courses/{course}/activities/{activity}/submissions', 'submissions')->name('courses.activities.submissions');
            Route::post('courses/{course}/activities/{activity}/grade/{student:id}', 'grade')->withoutScopedBindings()->name('courses.activities.grade');
            Route::get('courses/{course}/gradebook', 'gradebook')->name('courses.gradebook');
        });
        Route::scopeBindings()->controller(InstructorActivityMarksController::class)->group(function () {
            Route::post('courses/{course}/activities/import-marks', 'readImport')->name('courses.activities.import-marks.read');
            Route::get('courses/{course}/activities/import-marks', 'showImport')->name('courses.activities.import-marks');
            Route::put('courses/{course}/activities/import-marks/save', 'saveImport')->name('courses.activities.import-marks.save');
            Route::get('courses/{course}/activities/export-marks/{format}', 'export')->whereIn('format', ['csv', 'xlsx'])->name('courses.activities.export-marks');
            Route::get('courses/{course}/activities/{activity}/marks', 'edit')->name('courses.activities.marks');
            Route::put('courses/{course}/activities/{activity}/marks', 'update')->name('courses.activities.marks.update');
        });

        Route::scopeBindings()->controller(InstructorSamplePapersController::class)->group(function () {
            Route::get('courses/{course}/activities/{activity}/samples', 'show')->name('courses.activities.samples');
            Route::post('courses/{course}/activities/{activity}/samples', 'store')->name('courses.activities.samples.store');
            Route::get('courses/{course}/activities/{activity}/samples/{samplePaper}', 'file')->name('courses.activities.samples.file');
            Route::delete('courses/{course}/activities/{activity}/samples/{samplePaper}', 'destroy')->name('courses.activities.samples.destroy');
        });
        Route::post('course-categories', [InstructorCourseController::class, 'suggestCategory'])
            ->middleware('throttle:10,60')->name('course-categories.suggest');
    });

    Route::get('my/posts', MyPostsController::class)->name('posts.mine');
    // The edit form spoofs PUT, so the preview button (which reuses that form) can arrive as POST or PUT.
    Route::match(['post', 'put'], 'posts/preview', PostPreviewController::class)
        ->middleware(DecodeEncodedFormFields::class.':title,summary,body')->name('posts.preview');
    Route::get('posts/preview', fn () => to_route('posts.mine')->with('info', 'Previews open from the Preview button in the editor and are not saved.'));
    Route::post('posts/images', PostImageUploadController::class)->middleware('throttle:30,1')->name('posts.images.store');
    Route::get('posts/create', [PostEditorController::class, 'create'])->can('create', Post::class)->name('posts.create');
    Route::post('posts', [PostEditorController::class, 'store'])->can('create', Post::class)
        ->middleware(DecodeEncodedFormFields::class.':title,summary,body')->name('posts.store');
    Route::get('posts/{post}/edit', [PostEditorController::class, 'edit'])->can('update', 'post')->name('posts.edit');
    Route::put('posts/{post}', [PostEditorController::class, 'update'])->can('update', 'post')
        ->middleware(DecodeEncodedFormFields::class.':title,summary,body')->name('posts.update');
    Route::delete('posts/{post}', [PostEditorController::class, 'destroy'])->can('delete', 'post')->name('posts.destroy');
    Route::get('posts/{post}/changes', [PostChangesController::class, 'show'])->can('update', 'post')->name('posts.changes');
    Route::post('posts/{post}/changes/reviewed', [PostChangesController::class, 'markReviewed'])
        ->can('reviewAdminEdits', 'post')->name('posts.changes.reviewed');

    Route::post('posts/{post}/share-links', [PostShareLinkController::class, 'store'])->middleware('throttle:20,1')->name('posts.share-links.store');
    Route::put('posts/{post}/share-links/{shareLink}', [PostShareLinkController::class, 'update'])->scopeBindings()->name('posts.share-links.update');
    Route::delete('posts/{post}/share-links/{shareLink}', [PostShareLinkController::class, 'destroy'])->scopeBindings()->name('posts.share-links.destroy');
    Route::post('posts/{post}/shares', [PostShareController::class, 'store'])
        ->can('update', 'post')->middleware('throttle:10,1')->name('posts.shares.store');
    Route::post('posts/{post}/shares/{share}/resend', [PostShareController::class, 'resend'])
        ->can('update', 'post')->middleware('throttle:10,1')->scopeBindings()->name('posts.shares.resend');
    Route::delete('posts/{post}/shares/{share}', [PostShareController::class, 'destroy'])
        ->can('update', 'post')->scopeBindings()->name('posts.shares.destroy');
});

Route::middleware('auth')->group(function () {
    Route::post('posts/{post}/like', [PostLikeController::class, 'toggle'])
        ->can('like', 'post')
        ->middleware('throttle:60,1')
        ->name('posts.like');
    Route::get('posts/{post}/like', [PostLikeController::class, 'signInToLike'])->name('posts.like.sign-in');
    Route::get('my/likes', LikedPostsController::class)->name('likes.index');

    Route::get('posts/{post}/comments', [CommentController::class, 'signInToComment'])->name('comments.sign-in');
    Route::post('posts/{post}/comments', [CommentController::class, 'store'])
        ->middleware(['verified', 'throttle:10,1'])
        ->name('comments.store');
    Route::delete('comments/{comment}', [CommentController::class, 'destroy'])->name('comments.destroy');
    Route::patch('comments/{comment}/visibility', [CommentController::class, 'visibility'])->name('comments.visibility');
});

// Admin panel (Sneat). Admins only.
Route::prefix('admin')->name('admin.')->middleware(['auth', 'verified', 'admin'])->group(function () {
    Route::get('/', AdminDashboardController::class)->name('dashboard');
    Route::post('users/{user}/view-as', [AdminViewAsController::class, 'store'])->name('users.view-as');
    Route::resource('users', AdminUserController::class)->only(['index', 'edit', 'update', 'destroy']);
    Route::resource('categories', AdminCategoryController::class)->except(['show']);
    Route::get('courses', [AdminCourseController::class, 'index'])->name('courses.index');
    Route::get('courses/{course}', [AdminCourseController::class, 'show'])->name('courses.show');
    Route::get('courses/{course}/feedback', AdminFeedbackController::class)->name('courses.feedback');
    Route::post('courses/{course}/approve', [AdminCourseController::class, 'approve'])->name('courses.approve');
    Route::post('courses/{course}/send-back', [AdminCourseController::class, 'sendBack'])->name('courses.send-back');
    Route::post('courses/{course}/feature', [AdminCourseController::class, 'feature'])->name('courses.feature');
    Route::post('courses/{course}/archive', [AdminCourseController::class, 'archive'])->name('courses.archive');
    Route::get('course-changes', [AdminCourseChangeRequestController::class, 'index'])->name('course-changes.index');
    Route::post('course-changes/{changeRequest}/approve', [AdminCourseChangeRequestController::class, 'approve'])->name('course-changes.approve');
    Route::post('course-changes/{changeRequest}/reject', [AdminCourseChangeRequestController::class, 'reject'])->name('course-changes.reject');
    Route::get('academic-terms', [AdminAcademicTermController::class, 'index'])->name('academic-terms.index');
    Route::get('payments', [AdminPaymentController::class, 'index'])->name('payments.index');
    Route::post('payments/payouts/{instructor}', [AdminPaymentController::class, 'payout'])->name('payments.payout');
    Route::resource('course-categories', AdminCourseCategoryController::class)->except(['show'])->parameters(['course-categories' => 'courseCategory']);
    Route::post('course-categories/{courseCategory}/approve', [AdminCourseCategoryController::class, 'approve'])->name('course-categories.approve');
    Route::post('course-categories/{courseCategory}/move', [AdminCourseCategoryController::class, 'move'])->name('course-categories.move');
    Route::post('categories/{category}/move', [AdminCategoryController::class, 'move'])->name('categories.move');
    Route::get('posts', [AdminPostController::class, 'index'])->name('posts.index');
    Route::post('posts/{post}/unpublish', [AdminPostController::class, 'unpublish'])->name('posts.unpublish');
    Route::delete('posts/{post}', [AdminPostController::class, 'destroy'])->name('posts.destroy');
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('messages', [AdminContactMessageController::class, 'index'])->name('messages.index');
    Route::get('messages/{message}', [AdminContactMessageController::class, 'show'])->name('messages.show');
    Route::post('messages/{message}/unread', [AdminContactMessageController::class, 'markUnread'])->name('messages.unread');
    Route::delete('messages/{message}', [AdminContactMessageController::class, 'destroy'])->name('messages.destroy');
    Route::get('views', [AdminPostViewController::class, 'index'])->name('views.index');
    Route::put('views/settings', [AdminPostViewController::class, 'update'])->name('views.settings');
    Route::get('comments', [AdminCommentController::class, 'index'])->name('comments.index');
    Route::post('comments/bulk', [AdminCommentController::class, 'bulk'])->name('comments.bulk');
    Route::patch('comments/{comment}/visibility', [AdminCommentController::class, 'visibility'])->name('comments.visibility');
    Route::delete('comments/{comment}', [AdminCommentController::class, 'destroy'])->name('comments.destroy');
});

// Share links for private and restricted posts (e.g. sent on WhatsApp): link, then its code.
Route::get('s/{token}', [ShareLinkAccessController::class, 'show'])->where('token', '[A-Za-z0-9]{20,64}')->name('share-links.show');
Route::post('s/{token}', [ShareLinkAccessController::class, 'unlock'])->where('token', '[A-Za-z0-9]{20,64}')->middleware('throttle:post-access')->name('share-links.unlock');
Route::post('s/{token}/more-time', [ShareLinkAccessController::class, 'requestMoreTime'])->where('token', '[A-Za-z0-9]{20,64}')->middleware('throttle:5,60')->name('share-links.more-time');

// Invited readers of restricted posts: invite link, then the post password.
Route::get('posts/{post}/access', [PostAccessController::class, 'show'])->name('posts.access');
Route::post('posts/{post}/access', [PostAccessController::class, 'unlock'])->middleware('throttle:post-access')->name('posts.access.unlock');

// Registered last so fixed addresses such as /posts/create are matched first.
Route::get('posts/{post}', [PostController::class, 'show'])->name('posts.show');
Route::post('posts/{post}/shared', PostShareClickController::class)->middleware('throttle:30,1')->name('posts.shared');

/*
 * Addresses from the old muallam.com, sent permanently to their new home.
 */
Route::permanentRedirect('blogs', '/');
Route::permanentRedirect('blogs/{slug}', '/posts/{slug}')->where('slug', '[a-z0-9-]+');
Route::permanentRedirect('signup', '/register');
Route::permanentRedirect('{slug}/blogs', '/users/{slug}/posts')->where('slug', '[a-z0-9-]+');
