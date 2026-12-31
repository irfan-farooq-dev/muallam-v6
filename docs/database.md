# Muallam database design

Status: **draft for review**. Migrations are written only after this is approved.

Conventions
- MySQL, `utf8mb4_0900_ai_ci` (case-insensitive, so `Irfan-Farooq` and `irfan-farooq` collide).
- `role` and `status` are `varchar` columns validated by PHP backed enums, not MySQL `ENUM`, so new values need no schema change.
- Counters (`likes_count`, `views_count`, `comments_count`) are stored on `posts` and updated in the same transaction as the row that changes them.

## users

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| name | varchar(100) | |
| slug | varchar(60), unique | `irfan-farooq`, then `irfan-farooq-2`, ... |
| email | varchar(255), unique | |
| email_verified_at | timestamp, null | |
| password | varchar(255) | hashed |
| role | varchar(20), default `author` | `admin`, `author` |
| bio | text, null | |
| social_links | json, null | profile links shown with the bio: list of `{"platform", "url"}`; platform is a `SocialPlatform` enum value (linkedin, github, x, facebook, instagram, youtube, google_scholar, researchgate, orcid, tiktok, website), each link checked against that platform's pattern; at most 8, one per platform |
| is_bio_public | boolean, default true | enables `/users/{slug}/bio`; members can hide it in Profile |
| avatar | varchar(255), null | path on the public disk |
| slug_changed_at | timestamp, null | one change per 30 days |
| is_active | boolean, default true | admin can block a user |
| last_seen_at | timestamp, null, indexed | last activity (page view or the bell's once-a-minute check), written at most once a minute; "online" = within `muallam.online_minutes` (5) |
| show_online_status | boolean, default true | member can hide their green dot and "Last seen" from others (admins still see it) |
| teaches_courses | boolean, default false | shows the Teaching menu; turned on when the member creates a course |
| theme | varchar(10), default `system` | `ThemePreference` enum: `light`, `dark`, `system` (follows the device); applies to every site page while signed in, not the admin panel; the browser also keeps the last choice in the plain `muallam_theme` cookie, which guests' pages use (default: the device setting) |
| remember_token | varchar(100), null | |
| created_at, updated_at | timestamps | |

Slug rules: lowercase letters, digits and single hyphens; 3–50 characters; must not be a reserved word (`admin`, `api`, `login`, `register`, `logout`, `settings`, `profile`, `bio`, `users`, `posts`, `category`, ...); must not be any user's current slug **or** any slug in `user_slug_history`.

## user_slug_history

Old slugs keep redirecting (301) to the user's current profile and can never be claimed by anyone else.

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| user_id | FK → users, cascade on delete | |
| slug | varchar(60), unique | the retired slug |
| created_at | timestamp | when it was retired |

If a user later switches back to one of their own old slugs, that history row is deleted.

## categories

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| name | varchar(100), unique | |
| slug | varchar(120), unique | `/category/{slug}` |
| description | text, null | |
| sort_order | smallint unsigned, default 0 | |
| is_active | boolean, default true | |
| created_at, updated_at | timestamps | |

## posts

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| user_id | FK → users, cascade on delete | |
| category_id | FK → categories, null, null on delete | |
| title | varchar(200) | |
| slug | varchar(220), unique | set once at creation; never regenerated from title changes |
| summary | varchar(500), null | |
| body | longtext | HTML from Quill, sanitized on save |
| featured_image | varchar(255), null | |
| status | varchar(20), default `draft` | `draft`, `published`, `private`, `restricted` |
| access_password | varchar(255), null | hashed; required when `restricted` |
| allow_comments | boolean, default true | owner can switch comments off per post |
| likes_count | int unsigned, default 0 | |
| comments_count | int unsigned, default 0 | approved, non-deleted comments |
| views_count | int unsigned, default 0 | one count per session per post |
| published_at | timestamp, null | a future value means "scheduled" |
| created_at, updated_at | timestamps | |

Indexes: `(status, published_at)`, `(user_id, status)`, `category_id`.

Public visibility: `status = 'published' AND published_at <= NOW()`.

## post_images

Images placed inside the post body (diagrams, sketches, screenshots). The featured image stays in `posts.featured_image`.

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| user_id | FK → users, cascade on delete | uploader; used for upload limits |
| post_id | FK → posts, null, cascade on delete | null until the post is saved |
| path | varchar(255) | `posts/{user_id}/{uuid}.webp` on the public disk |
| alt | varchar(255), null | |
| width | smallint unsigned | |
| height | smallint unsigned | |
| size | int unsigned | bytes after compression |
| created_at, updated_at | timestamps | |

Indexes: `post_id`, `(user_id, post_id)`.

Flow:
1. Quill's image handler uploads the file to `POST /posts/images` instead of embedding base64 in the body.
2. The server accepts jpg/png/webp/gif up to 5 MB, resizes to max 1600px wide, converts to WebP (Intervention Image) and returns the URL; Quill inserts `<img src alt width height>`.
3. On post save, image URLs found in `body` are attached to the post (`post_id` set).
4. A daily job deletes files and rows for images still unattached after 24 hours and images no longer referenced in their post's body.

The featured image goes through the same resize step but is stored only as a path on `posts`.

## likes

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| user_id | FK → users, cascade on delete | |
| post_id | FK → posts, cascade on delete | |
| created_at | timestamp | |

Unique `(user_id, post_id)`; index `post_id`.

## comments

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| post_id | FK → posts, cascade on delete | |
| user_id | FK → users, cascade on delete | only signed-in users can comment |
| parent_id | FK → comments, null, cascade on delete | one level of replies |
| body | text | plain text, max 2000 characters |
| is_approved | boolean, default true | admin/owner can hide a comment |
| created_at, updated_at | timestamps | |
| deleted_at | timestamp, null | soft delete, so replies stay readable ("comment removed") |

Index `(post_id, parent_id, created_at)`.

## post_shares

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| post_id | FK → posts, cascade on delete | |
| email | varchar(255) | |
| token_hash | char(64), unique | SHA-256 of the invite token; the raw token exists only in the email |
| last_accessed_at | timestamp, null | |
| created_at, updated_at | timestamps | |

Unique `(post_id, email)`. Revoking access deletes the row.

Restricted flow: invite email link `/posts/{slug}/access?token=…` → token matched by hash → visitor enters the post password → session key `unlocked_post_{id}` grants access. No account needed.

## post_share_links

Links that open a **private or restricted** post for anyone who also knows the link's code (e.g. sent on WhatsApp or Facebook). Managed in the post editor ("Share with a link"); readers open `/s/{token}`, enter the code, and this browser session may read the post until the link expires or is deleted. An expired link lets the reader ask the owner for more time (notification); setting a new expiry clears the request.

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| post_id | FK → posts, cascade on delete | |
| token | varchar(64), unique | random 40 characters; part of the link (the owner copies it again later) |
| code | text | 4–8 digits, stored **encrypted** (cast) so the owner can copy it again; compared in constant time; 5 tries per minute per link and IP |
| channel | varchar(20), null | `whatsapp`, `facebook`, `other` |
| recipient | varchar(100), null | WhatsApp number with country code, Facebook name, or a name |
| expires_at | timestamp, null | null = no expiry |
| extension_requested_at | timestamp, null | a reader of the expired link asked for more time |
| extension_message | varchar(500), null | their optional note |
| views_count | int unsigned, default 0 | times the right code was entered |
| last_used_at | timestamp, null | |
| created_at, updated_at | timestamps | |

Deleting the row turns the link off. A post that is no longer private or restricted can't be opened through its links.

## post_admin_edits

The author's version of a post from just before an admin changed its words, so the author can see what changed (word-by-word highlights, shown only to the author and admins). Readers always see the plain current post.

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| post_id | FK → posts, cascade on delete | |
| editor_id | FK → users, null, null on delete | the admin who last changed it |
| previous_title | varchar(255) | |
| previous_summary | text, null | |
| previous_body | longtext | |
| resolved_at | timestamp, null | set when the author marks it reviewed or saves the post |
| created_at, updated_at | timestamps | updated_at = latest admin change |

Indexes: `(post_id, resolved_at)`.

Rules: at most one open row per post. Further admin edits keep the first row (so the comparison stays against the author's own version). Only title, summary and body changes open a row.

## contact_messages

Messages sent from the contact page (`/contact-us`), read by admins in Admin > Messages. Admins reply from their own email.

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| user_id | FK → users, null, null on delete | set when the sender was signed in |
| name | varchar(100) | |
| email | varchar(255) | |
| subject | varchar(30) | `ContactSubject` enum: general_feedback, suggestion, complaint, marketing, technical_issue |
| message | text | max 5000 characters |
| ip_address | varchar(45), null | for blocking abuse |
| read_at | timestamp, null | set when an admin opens it |
| created_at, updated_at | timestamps | |

Indexes: `(read_at, created_at)`.

## notifications

Laravel's standard database notifications table (`php artisan make:notifications-table`), shown by the bell in the site header and the admin navbar. In-site only, no emails.

| Column | Type | Notes |
|---|---|---|
| id | uuid PK | |
| type | varchar | always `App\Notifications\SiteNotification` |
| notifiable_type, notifiable_id | morph | the user it is for |
| data | text (JSON) | `kind` (`NotificationKind`), `message`, `excerpt`, `url` (site-relative), plus `post_id` / `comment_id` / `actor_ids` |
| read_at | timestamp, null | |
| created_at, updated_at | timestamps | |

Rules: nobody is notified of their own actions. Likes and admin edits on the same post update the existing unread notification ("Ali and 2 others liked…"). Deleting a user deletes their notifications; `notifications:prune` (daily) deletes ones read more than 90 days ago.

## post_views

The view log behind Admin > Views. One row per counted post view (same rule as `posts.views_count`: once per visitor session, never the author), written only while the `log_view_countries` setting is on. Bots are skipped (by browser name, or when the browser names no language). The country comes from a free IP lookup (config `muallam.country_lookup_url`, cached 30 days per hashed IP) after the page is sent; the IP itself is never stored.

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| post_id | FK posts, cascade on delete | |
| user_id | FK users, null, null on delete | the reader, when signed in |
| country_code | char(2), null | ISO code, e.g. `PK`; null = unknown or local address |
| source | varchar(100), null | the site the reader came from (`App\Support\VisitSource`): Facebook, Google, or its address; null = not known or this site |
| viewed_at | timestamp | indexed; also (`post_id`, `viewed_at`) |

`views:prune` (daily) deletes rows older than 365 days.

## post_share_clicks

Uses of the share buttons under public posts, shown on Admin > Views and Admin > Posts. Counted once per button and visitor session; who used it isn't stored. (Invitations to restricted posts are `post_shares`, links with a code `post_share_links`.)

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| post_id | FK posts, cascade on delete | |
| channel | varchar(20) | `PostShareClick::CHANNELS`: facebook, whatsapp, linkedin, x, telegram, email, copy, device |
| shared_at | timestamp | indexed |

## settings

Site-wide switches admins change in the admin panel, read through `Setting::get()` / `Setting::enabled()` (cached, defaults in `Setting::DEFAULTS`).

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| key | varchar(100), unique | e.g. `log_view_countries` |
| value | text, null | `'1'` / `'0'` for switches |
| created_at, updated_at | timestamps | |

## Courses module

Plan and decisions: `docs/courses-module.md`. Models live in `App\Models\Course`, enums in `App\Enums\Course`. Status columns are `varchar` checked by those enums. Course files (materials, attachments, payment proofs, submissions) go on the **private** disk and are downloaded through a permission check; their paths are hidden from JSON.

### course_categories

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| name | varchar(100), unique | |
| slug | varchar(120), unique | |
| description | varchar(300), null | |
| sort_order | smallint unsigned, default 0 | |
| is_active | boolean, default false | admins save theirs active; a member's suggestion stays inactive until approved |
| suggested_by | FK users, null, null on delete | set for suggestions |
| created_at, updated_at | timestamps | |

Seeded (`CourseCategorySeeder`, run by `site:deploy`, creates only missing ones, matched by slug): Programming & Software, Cloud & Infrastructure, Data & AI, Quran & Islamic Studies, Languages, Personal & Professional Skills. Broad areas; the course title and code carry the exact topic. An admin who changes a seeded category's slug gets the old one back on the next deploy, so rename the name only, or hide it (inactive) instead.

### courses

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| instructor_id | FK users, cascade on delete | |
| course_category_id | FK course_categories, null, null on delete | |
| delivery_mode | varchar(20), default `instructor_led` | `CourseDeliveryMode`: instructor_led, self_paced. Self-paced courses have no dates, no student minimum or maximum and no late joining (the form request clears them); they take students while enrolling or in progress, and "completed" means closed to new students |
| code | varchar(30), null | e.g. `CS-101` |
| title | varchar(200) | |
| slug | varchar(220), unique | |
| summary | text, null | |
| description | longtext, null | |
| thumbnail | varchar(255), null | public image path |
| is_free | boolean, default true | |
| fee_amount | decimal(10,2), default 0 | |
| currency | char(3), default `PKR` | ISO 4217; one price per course for now |
| payment_instructions | text, null | how to pay a paid course (bank, JazzCash, ...) until online payments; shown only to signed-in members asking to join and to students waiting for approval; required before a paid course can be sent for review |
| min_students | int unsigned, default 1 | |
| max_students | int unsigned, null | null = no limit |
| start_date | date, null | moving it is how an instructor "extends" when too few enrolled; may be up to a year in the past for a class already running elsewhere |
| end_date | date, null | shown with the start date; not before it |
| allows_late_joining | boolean, default false | students may still enrol once classes have started (`in_progress`) |
| join_code | varchar(12), null | set = invite only: left out of the public course list; the page (noindex) opens only for its instructor, admins, people with an enrolment and visitors who came with the code (join link `/courses/{slug}?code=…`, remembered for the browser session); free previews stay closed. Enrolling needs this code (4–12 upper-case letters/digits) |
| pass_mark | tinyint unsigned, default 60 | percent needed to pass this course's quizzes (1–100) |
| gives_certificates | boolean, default true | students who finish get a certificate |
| degree_program | varchar(150), null | university class details (invite-only courses): e.g. BS Information Technology |
| batch | varchar(50), null | e.g. BSIT 2023-27 |
| semester_number | tinyint unsigned, null | 1–12 |
| class_section | varchar(100), null | e.g. Morning F23 M OC |
| duplicated_from_id | FK → courses, null, null on delete | the course this one was copied from ("Duplicate course") |
| academic_term_id | FK → academic_terms, null, null on delete | the university semester an instructor-led class follows (Schedule tab) |
| join_email_domain | varchar(100), null | university classes: only members whose email is at this domain (or a subdomain) can join |
| roster_only | boolean, default false | only members whose email is on the course roster (and not dropped) can join |
| results_visible | boolean, default false | roster students see their marks (Results tab) |
| feedback_open | boolean, default false | students can answer the feedback form |
| feedback_token | varchar(40), null, unique | the class's feedback link for students without an account |
| feedback_email_domain | varchar(100), null | emails that may use that link; with neither limit set the link is off |
| feedback_roster_only | boolean, default false | only students on the roster may use that link |
| rating_average | decimal(3,2), null | average of visible reviews; null = none |
| rating_count | int unsigned, default 0 | visible reviews |
| status | varchar(20), default `draft` | `CourseStatus`: draft, pending_review, enrolling, in_progress, completed, cancelled, archived |
| is_featured | boolean, default false | set by admins |
| review_note | text, null | admin's reason when sending a course back |
| approved_at | timestamp, null | |
| approved_by | FK users, null, null on delete | |
| content_updated_at | timestamp, null | set when sections, lessons, materials, quizzes, questions or activities are added, changed or removed; shown as "Last updated" on self-paced course pages |
| created_at, updated_at | timestamps | |

Index: `(status, start_date)`. Listed publicly: status in enrolling, in_progress, completed, and no `join_code`.

### course_sections

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| course_id | FK courses, cascade on delete | |
| title | varchar(255) | |
| description | text, null | |
| sort_order | int unsigned, default 0 | |
| created_at, updated_at | timestamps | |

Index: `(course_id, sort_order)`.

### course_lectures

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| course_section_id | FK course_sections, cascade on delete | |
| post_id | FK posts, null, null on delete | the instructor's own post (checked in the form request); approved students may read it even if private/restricted |
| title | varchar(255) | |
| summary | text, null | |
| video_url | varchar(500), null | lesson video: a YouTube link (unlisted works), played through youtube-nocookie.com |
| duration_minutes | smallint unsigned, null | length shown in the syllabus; summed on the course page |
| meeting_url | varchar(500), null | Zoom / Meet / YouTube; not used by self-paced courses |
| scheduled_at | timestamp, null | UTC, shown in each reader's time zone; not used by self-paced courses |
| is_free_preview | boolean, default false | |
| sort_order | int unsigned, default 0 | |
| created_at, updated_at | timestamps | |

Index: `(course_section_id, sort_order)`.

### lecture_materials

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| course_lecture_id | FK course_lectures, cascade on delete | |
| title | varchar(255) | |
| kind | varchar(10), default `file` | `MaterialKind`: file, link |
| file_path | varchar(500), null | private disk; hidden from JSON |
| url | varchar(500), null | for links |
| original_name | varchar(255), null | download name |
| mime_type | varchar(100), null | |
| file_size | bigint unsigned, null | bytes |
| sort_order | int unsigned, default 0 | |
| created_at, updated_at | timestamps | |

### course_enrollments

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| course_id | FK courses, cascade on delete | |
| user_id | FK users, cascade on delete | the student |
| status | varchar(20), default `pending` | `EnrollmentStatus`: pending, approved, rejected, dropped, cancelled |
| fee_paid | decimal(10,2), default 0 | |
| currency | char(3), null | |
| course_promo_code_id | FK course_promo_codes, null, null on delete | promo code used on a manual request (or a card payment) |
| amount_due | decimal(10,2), null | what a manual request was asked to pay after the promo code; approval copies it into `fee_paid` |
| payment_reference | varchar(255), null | entered by hand for manual payments; "Paid by card" for Stripe |
| payment_proof_path | varchar(500), null | private disk; hidden from JSON |
| note | text, null | e.g. reason for rejection |
| approved_at | timestamp, null | |
| approved_by | FK users, null, null on delete | instructor or admin |
| last_lecture_id | FK course_lectures, null, null on delete | the lesson the student opened last ("Continue") |
| last_studied_at | timestamp, null | when they last opened a lesson |
| completed_at | timestamp, null | when the student finished: self-paced, every lesson done and required quizzes passed; instructor-led, required quizzes passed when the instructor marks the course completed; or set by the instructor |
| created_at, updated_at | timestamps | |

Unique `(course_id, user_id)`; index `(user_id, status)`.

### lecture_progress

One row per lesson a student marked as done. Deleting a lecture or an enrolment deletes its rows, so progress always counts the current syllabus.

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| course_enrollment_id | FK course_enrollments, cascade on delete | |
| course_lecture_id | FK course_lectures, cascade on delete | |
| completed_at | timestamp | |
| created_at, updated_at | timestamps | |

Unique `(course_enrollment_id, course_lecture_id)`.

### course_promo_codes

Discount codes an instructor makes for a paid course. Matched in upper case; shared as `/courses/{slug}?promo=CODE`.

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| course_id | FK courses, cascade on delete | |
| code | varchar(30) | upper-case letters, digits, - and _ |
| discount_type | varchar(10), default `percent` | `PromoDiscountType`: percent, amount |
| discount_value | decimal(10,2) | percent (up to 100; 100 = free) or an amount in the course currency (up to the fee) |
| max_uses | int unsigned, null | null = no limit |
| used_count | int unsigned, default 0 | counted when a card payment is confirmed or a manual request is approved |
| is_public | boolean, default false | a sale: applied for every visitor without typing the code |
| is_active | boolean, default true | switched off by the instructor (used codes can't be deleted) |
| starts_at, expires_at | timestamp, null | UTC |
| created_at, updated_at | timestamps | |

Unique `(course_id, code)`.

### course_payments

Card payments through Stripe Checkout, paid into Muallam's account; instructors' shares are paid out by hand (Admin > Payments). Rows keep copies of the title and amounts, so they survive deleted courses or members.

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| course_id | FK courses, null, null on delete | |
| user_id | FK users, null, null on delete | the student |
| instructor_id | FK users, null, null on delete | who is owed the share |
| course_enrollment_id | FK course_enrollments, null, null on delete | set when paid |
| course_promo_code_id | FK course_promo_codes, null, null on delete | |
| course_title | varchar(200) | copy at payment time |
| promo_code | varchar(30), null | copy |
| provider | varchar(20), default `stripe` | |
| provider_session_id | varchar(255), null, unique | Stripe Checkout Session id |
| provider_payment_id | varchar(255), null | Stripe PaymentIntent id |
| status | varchar(20), default `pending` | `PaymentStatus`: pending, paid, failed, expired, refunded |
| currency | char(3) | |
| list_amount, discount_amount, amount | decimal(10,2) | fee, promo discount, charged |
| commission_percent | decimal(5,2) | `MUALLAM_COURSE_COMMISSION_PERCENT` at the time |
| platform_fee, instructor_amount | decimal(10,2) | Muallam's commission and the instructor's share of `amount` |
| paid_at | timestamp, null | |
| paid_out_at | timestamp, null | when an admin recorded paying the instructor |
| created_at, updated_at | timestamps | |

Indexes: `(status, paid_at)`, `(instructor_id, status)`.

### course_quizzes

Quizzes in a section, or the course's one final quiz (`course_section_id` null). Students see published ones only.

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| course_id | FK courses, cascade on delete | |
| course_section_id | FK course_sections, null, cascade on delete | null = the final quiz (one per course, checked in PHP) |
| title | varchar(255) | |
| description | text, null | |
| is_required | boolean, default true | required quizzes count towards completion (phase D) |
| is_published | boolean, default false | needs at least one question; deleting the last question unpublishes |
| time_limit_minutes | smallint unsigned, null | null = no limit; checked on the server with 2 minutes' grace |
| max_attempts | tinyint unsigned, null | null = unlimited |
| shuffle_questions | boolean, default false | fixed order per attempt |
| sort_order | int unsigned, default 0 | |
| created_at, updated_at | timestamps | |

Index: `(course_id, sort_order)`.

### quiz_questions

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| course_quiz_id | FK course_quizzes, cascade on delete | |
| type | varchar(20), default `single` | `QuestionType`: single (one right answer), multiple (tick all that apply) |
| prompt | text | |
| explanation | text, null | shown after submitting |
| points | tinyint unsigned, default 1 | all or nothing: full points only for exactly the right options |
| sort_order | int unsigned, default 0 | |
| created_at, updated_at | timestamps | |

Index: `(course_quiz_id, sort_order)`.

### quiz_options

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| quiz_question_id | FK quiz_questions, cascade on delete | |
| text | varchar(500) | |
| is_correct | boolean, default false | hidden from JSON; never sent to the page before submitting |
| sort_order | int unsigned, default 0 | |
| created_at, updated_at | timestamps | |

### quiz_attempts

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| course_quiz_id | FK course_quizzes, cascade on delete | |
| course_enrollment_id | FK course_enrollments, cascade on delete | |
| answers | json, null | `{question_id: [option_id, ...]}` |
| score, max_score | decimal(7,2), null | set on submit |
| percent | tinyint unsigned, null | |
| passed | boolean, null | |
| pass_mark | tinyint unsigned, null | copy of the course's pass mark at submit time |
| started_at | timestamp | |
| submitted_at | timestamp, null | null = in progress |
| created_at, updated_at | timestamps | |

Index: `(course_quiz_id, course_enrollment_id)`.

### course_certificates

One per finished enrolment (when the course gives certificates). Names and title are copied at issue time, so the public check page `/certificates/{code}` keeps working after renames or deletions. The PDF is drawn on request (FPDF), not stored.

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| code | varchar(20), unique | e.g. `K7QM-4XPA-R2TB` (no 0/O, 1/I/L); printed on the certificate |
| course_enrollment_id | FK course_enrollments, null, unique, null on delete | |
| course_id | FK courses, null, null on delete | |
| user_id | FK users, null, null on delete | the student |
| student_name, course_title | varchar(255) | copies |
| instructor_name | varchar(255), null | copy |
| delivery_mode | varchar(20) | `CourseDeliveryMode` copy |
| issued_at | timestamp | |
| issued_by | FK users, null, null on delete | null = issued automatically |
| revoked_at | timestamp, null | withdrawn by the instructor; the check page says it is no longer valid and the PDF is gone; issuing again clears it (same code) |
| revoked_reason | varchar(500), null | shown on the check page |
| created_at, updated_at | timestamps | |

### course_updates

"What's new" notes from the instructor, shown on the course page (latest 5) and in the classroom (latest 3). Posting one can notify the approved students.

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| course_id | FK courses, cascade on delete | |
| user_id | FK users, null, null on delete | who posted it |
| title | varchar(150) | |
| body | text | plain text, line breaks kept |
| created_at, updated_at | timestamps | |

Index: `(course_id, created_at)`.

### course_change_requests

Once a course is approved, its instructor can't change the main details (format, title, code, category, summary, description, cover image, price) on their own; they ask, and an admin applies or turns the request down (Admin > Course changes). One pending request per course; asking again replaces it.

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| course_id | FK courses, cascade on delete | |
| user_id | FK users, null, null on delete | the instructor who asked |
| changes | json | only the changed fields with their new values; `thumbnail` = path of the new image, stored when asked (deleted if turned down or withdrawn) |
| previous | json | the same fields' values when asked |
| reason | text | why the change is needed |
| status | varchar(20), default `pending` | `ChangeRequestStatus`: pending, approved, rejected, withdrawn |
| review_note | text, null | the admin's note (required when turning down) |
| reviewed_by | FK users, null, null on delete | |
| reviewed_at | timestamp, null | |
| created_at, updated_at | timestamps | |

Indexes: `(status, created_at)`, `(course_id, status)`.

### course_reviews

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| course_id | FK courses, cascade on delete | |
| user_id | FK users, cascade on delete | the student |
| rating | tinyint unsigned | 1–5 |
| body | text, null | |
| instructor_reply | text, null | one public reply |
| replied_at | timestamp, null | |
| is_hidden | boolean, default false | hidden by an admin; not counted in the course's rating |
| created_at, updated_at | timestamps | |

Unique `(course_id, user_id)`; index `(course_id, is_hidden, created_at)`. Approved students review once they've started (self-paced: a lesson done or finished; instructor-led: classes started).

### course_feedback

Answers to the feedback form (questions: `App\Services\Course\FeedbackQuestions`). Instructors only see the answers; who sent them shows only on Admin > Courses > Feedback, and not to an admin who teaches the course.

| Column | Type | Notes |
|---|---|---|
| id | uuid PK | fully random (version 4), so the instructor's results don't follow the order of answering |
| course_id | FK courses, cascade on delete | |
| respondent_key | varchar(255) | `roster:{id}`, `user:{id}` or `email:{address}`; one answer per student |
| user_id | FK users, null, null on delete | the student's account |
| course_roster_entry_id | FK course_roster_entries, null, null on delete | |
| email | varchar(255), null | the confirmed address, when sent through the email link |
| is_from_link | boolean, default false | sent through the email link |
| answers | json | question key => 1–5, option or text; skipped questions are left out |
| created_at | timestamp | |

Unique `(course_id, respondent_key)`.

### course_questions

The course's Q&A in the classroom; everyone in the course reads and replies.

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| course_id | FK courses, cascade on delete | |
| user_id | FK users, cascade on delete | who asked |
| course_lecture_id | FK course_lectures, null, null on delete | the lesson it is about |
| title | varchar(200) | |
| body | text | |
| replies_count | int unsigned, default 0 | |
| answered_at | timestamp, null | first reply by the instructor or an admin; cleared if those replies are deleted |
| last_activity_at | timestamp, null | asked or last replied; list order |
| created_at, updated_at | timestamps | |

Index `(course_id, last_activity_at)`.

### course_question_replies

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| course_question_id | FK course_questions, cascade on delete | |
| user_id | FK users, cascade on delete | |
| body | text | |
| created_at, updated_at | timestamps | |

### academic_terms

A university semester an instructor enters from the university's calendar (Teaching > Academic terms) and reuses for all their courses that semester. No admin approval; admins see all terms (Admin > Academic terms) and can edit any. Instructor-led courses that follow it get their classes from their weekly timetable inside its dates, skipping days its events block.

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| user_id | FK users, null, null on delete | the instructor who entered it (owner); only they and admins change it |
| name | varchar(150) | e.g. PU FCIT Fall 2026 |
| institution | varchar(150), null | |
| classes_start_on | date | first teaching day |
| classes_end_on | date | last teaching day (before the final exams); at most a year after the start |
| is_shared | boolean, default false | other instructors can pick it for their courses (but not change it) |
| created_at, updated_at | timestamps | |

### academic_term_events

An entry on a term's calendar.

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| academic_term_id | FK academic_terms, cascade on delete | |
| kind | varchar(20) | `AcademicEventKind`: break, holiday, midterm_exams, final_exams, deadline, other; the first midterm_exams event splits classes into "before" and "after the midterm" |
| title | varchar(200) | |
| starts_on, ends_on | date | one-day events have the same day twice |
| blocks_classes | boolean, default false | no classes on these days (on by default for breaks, holidays and exams) |
| created_at, updated_at | timestamps | |

Index: `(academic_term_id, starts_on)`. Adding, changing or removing an event, or changing the term's dates, re-syncs every course that follows the term.

### course_timetable_slots

Weekly class times of an instructor-led course (Schedule tab).

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| course_id | FK courses, cascade on delete | |
| weekday | tinyint unsigned | ISO: 1 = Monday ... 7 = Sunday |
| starts_at, ends_at | time | |
| room | varchar(100), null | |
| created_at, updated_at | timestamps | |

### course_class_sessions

One class meeting, made from the timetable (`ClassScheduler`) or added by hand (a make-up class). Attendance (U4) will hang off these rows.

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| course_id | FK courses, cascade on delete | |
| course_lecture_id | FK course_lectures, null, null on delete | the lesson (notes) for the class |
| timetable_at | datetime, null | the timetable time it was made for; null = make-up class. Kept when the instructor moves the class, so syncing recognises it |
| held_on | date | |
| starts_at, ends_at | time | |
| room | varchar(100), null | |
| status | varchar(20), default `scheduled` | `ClassSessionStatus`: scheduled, cancelled |
| cancelled_by_term | boolean, default false | cancelled because a term event blocks the day; such classes come back when the event is removed. Classes the instructor called off stay cancelled |
| note | varchar(255), null | reason for calling it off (or the event's title), or a note for students |
| created_at, updated_at | timestamps | |

Indexes: `(course_id, held_on)`; unique `(course_id, timetable_at)`. Syncing deletes timetable classes that no longer fit only when they are still to come; past ones stay. Moved classes are left alone.

### course_roster_entries

A university class's list of students (Roster tab): imported from the university's CSV or added by hand, before students sign up. A member joining the course with the row's email is linked to it (also when the roster is imported after they joined); the instructor can link a member who joined with another email. Attendance and results (U4, U5) follow these rows.

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| course_id | FK courses, cascade on delete | |
| user_id | FK users, null, null on delete | the member, once joined |
| roll_number | varchar(30) | upper case, no spaces (e.g. BITF23M001) |
| name | varchar(150) | as on the university list |
| email | varchar(255), null | lower case |
| dropped_on | date, null | set = dropped from that day (attendance NA from then); dropping can also set the enrolment to `dropped` |
| drop_reason | varchar(255), null | |
| marks_email_status | varchar(10), null | `MarksEmailStatus`: queued, sent, failed |
| marks_emailed_at | timestamp, null | when their marks sheet was last emailed |
| created_at, updated_at | timestamps | |

Indexes: unique `(course_id, roll_number)`; `(course_id, email)`; `(course_id, user_id)`.

### class_attendances

A roster student's mark for one class (Attendance tab). NA is not stored: it is shown for students dropped on or before the class day, and saving a class removes marks for them. A class with marks counts as conducted.

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| course_class_session_id | FK course_class_sessions, cascade on delete | |
| course_roster_entry_id | FK course_roster_entries, cascade on delete | |
| status | varchar(20) | `AttendanceMark`: present, absent, leave (leave counts as absent) |
| created_at, updated_at | timestamps | |

Indexes: unique `(course_class_session_id, course_roster_entry_id)`; `course_roster_entry_id`.
### course_assessments

A part of a university class's marks scheme (Results tab), worth `weight` of 100.

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| course_id | FK courses, cascade on delete | |
| kind | varchar(20) | `AssessmentKind`: activities or quizzes (sessional categories; quizzes = the online quizzes' best attempts), exam |
| name | varchar(50) | e.g. Assignments, Midterm |
| weight | decimal(5,2) | the parts add up to at most 100 |
| activity_type | varchar(255), null | activities: the `course_activities.activity_type` it counts (case-insensitive), or several: "Lab, Assignment" |
| weigh_by_marks | boolean, default false | activities, quizzes: count by marks instead of each item equally |
| count_best | tinyint unsigned, null | activities, quizzes: only each student's best N count (null: all) |
| out_of | decimal(6,2), null | exam: the paper's total; marks are scaled to the weight |
| held_on | date, null | exam: its day, when known |
| breakdown | json, null | exam kept per CLO: `[{"name": "CLO 1", "out_of": 30}, ...]` |
| marks_hidden | boolean, default false | exam: imported marks not shown to students yet |
| sort_order | smallint unsigned | |
| created_at, updated_at | timestamps | |

Index: `(course_id, sort_order)`.

### course_exam_marks

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| course_assessment_id | FK course_assessments, cascade on delete | an exam part |
| course_roster_entry_id | FK course_roster_entries, cascade on delete | |
| obtained | decimal(6,2) | out of the exam's `out_of` |
| is_absent | boolean, default false | missed it; `obtained` is 0 |
| absence_note | varchar(255), null | why they were absent, e.g. "SSI Visit"; only while `is_absent` |
| breakdown | json, null | marks per CLO: `{"CLO 1": 28.5, ...}` |
| created_at, updated_at | timestamps | |

Indexes: unique `(course_assessment_id, course_roster_entry_id)`; `course_roster_entry_id`.
### course_activities

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| course_id | FK courses, cascade on delete | |
| course_section_id | FK course_sections, null, null on delete | |
| course_class_session_id | FK course_class_sessions, null, null on delete | the class it is held in; highlighted on the attendance sheet |
| post_id | FK posts, null, null on delete | |
| activity_type | varchar(50) | free label: Assignment, Lab, Quiz, Viva, ... |
| title | varchar(255) | |
| instructions | longtext, null | |
| attachment_path | varchar(500), null | private disk; hidden from JSON |
| attachment_name | varchar(255), null | |
| total_marks | decimal(6,2), default 10 | |
| requires_submission | boolean, default true | students hand in on the website |
| submission_link | varchar(500), null | students hand in through this outside link (e.g. a Google Form) instead |
| due_at | timestamp, null | UTC |
| allow_late | boolean, default false | |
| is_published | boolean, default false | students see published ones only |
| marks_hidden | boolean, default false | imported marks not shown to students yet |
| sort_order | int unsigned, default 0 | |
| created_at, updated_at | timestamps | |

Index: `(course_id, sort_order)`.

### activity_submissions

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| course_activity_id | FK course_activities, cascade on delete | |
| user_id | FK users, null, cascade on delete | the student; empty for marks given to a roster row before the student joined |
| course_roster_entry_id | FK course_roster_entries, null, cascade on delete | university classes: the student's roster row (marks for students without an account) |
| submission_text | longtext, null | |
| file_path | varchar(500), null | private disk; hidden from JSON |
| original_name | varchar(255), null | |
| mime_type | varchar(100), null | |
| obtained_marks | decimal(6,2), null | |
| is_absent | boolean, default false | missed it; `obtained_marks` is 0 |
| absence_note | varchar(255), null | why they were absent, e.g. "SSI Visit"; only while `is_absent` |
| feedback | text, null | |
| status | varchar(20), default `submitted` | `SubmissionStatus`: submitted, late, graded, resubmit |
| submitted_at | timestamp, null | updated on resubmission |
| graded_at | timestamp, null | |
| graded_by | FK users, null, null on delete | |
| created_at, updated_at | timestamps | |

Unique `(course_activity_id, user_id)`; unique `(course_activity_id, course_roster_entry_id)`.

### activity_sample_papers

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | |
| course_activity_id | FK course_activities, cascade on delete | |
| course_roster_entry_id | FK course_roster_entries, null, null on delete | whose paper it is |
| position | varchar(10) | `SamplePosition`: highest, average, lowest |
| file_path | varchar(500) | private disk; hidden from JSON |
| original_name | varchar(255) | |
| mime_type | varchar(100), null | |
| created_at, updated_at | timestamps | |

Index: `(course_activity_id, position)`. Several files (pages) per position; one student per position.

## Laravel default tables

`password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`.

## Deferred

- `personal_access_tokens` (Sanctum) and `users.fcm_token` for the mobile app
- `notifications`
- Serving images of private/restricted posts through a permission-checking controller (for now they use unguessable names on the public disk)
- Image captions (needs a custom Quill extension; alt text is supported now)

## Relationships

```
users 1─* posts *─1 categories
users 1─* user_slug_history
users 1─* likes *─1 posts
users 1─* comments *─1 posts
comments 1─* comments (replies via parent_id)
posts 1─* post_shares
posts 1─* post_share_links
posts 1─* post_images *─1 users (uploader)
posts 1─* post_admin_edits *─1 users (editor)
posts 1─* post_views *─1 users (reader, optional)
posts 1─* post_share_clicks
users 1─* courses (instructor) *─1 course_categories
courses 1─* course_sections 1─* course_lectures 1─* lecture_materials
course_lectures *─1 posts (optional)
courses 1─* course_enrollments *─1 users (student)
course_enrollments 1─* lecture_progress *─1 course_lectures
courses 1─* course_promo_codes
courses 1─* course_updates *─1 users (author)
courses 1─* course_change_requests *─1 users (instructor, reviewer)
courses 1─* course_reviews *─1 users (student)
courses 1─* course_feedback *─1 users (student, optional)
courses 1─* course_questions 1─* course_question_replies *─1 users
course_questions *─1 course_lectures (optional)
users 1─* academic_terms (owner)
academic_terms 1─* academic_term_events
academic_terms 1─* courses (optional)
courses 1─* course_roster_entries *─1 users (optional)
course_class_sessions 1─* class_attendances *─1 course_roster_entries
courses 1─* course_assessments 1─* course_exam_marks *─1 course_roster_entries
courses 1─* course_timetable_slots
courses 1─* course_class_sessions *─1 course_lectures (optional)
courses 1─* course_payments *─1 users (student, instructor)
courses 1─* course_quizzes 1─* quiz_questions 1─* quiz_options
course_quizzes *─1 course_sections (null = final quiz)
course_quizzes 1─* quiz_attempts *─1 course_enrollments
course_enrollments 1─1 course_certificates (optional)
courses 1─* course_activities 1─* activity_submissions *─1 users (student)
course_activities *─1 course_sections, posts (optional)
```
