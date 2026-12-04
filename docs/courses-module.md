# Courses module: plan and reviewed design

Status: **phases 1–5 built** (tables, models, categories; instructor studio, category suggestions, admin review, public course list and pages; syllabus builder with sections, lectures, private materials and links, meeting links, linked posts and free previews; enrolment with manual approval for paid courses, start/complete/cancel, My learning, classroom, linked private posts for approved students; activities, hand-ins, late work, grading, redo requests, gradebook). Paid courses carry payment instructions (signed-in members only). Open: online payments; study.muallam.com, 29 Nov 2026. Currency: one per course for now (the open question below). Listed courses can still be edited by their instructor without a new review. Ongoing classes taught elsewhere (4 Dec 2026): start date up to a year back, optional end date, late joining after classes start, and invite-only courses with a join code and join link.

Self-paced courses (phase A, 4 Dec 2026): courses are instructor-led or self-paced. Lessons can have a YouTube video (unlisted) and a length; students mark lessons as done, see their progress and continue where they left off; instructors see each student's progress. PDFs instructors upload (lesson materials, activity attachments) get a faint horizontal watermark and a "Downloaded from muallam.com" footer on every page (FPDF/FPDI, `App\Services\Pdf\PdfStamper`); PDFs the free parser can't read are kept unchanged. Browser `confirm()` dialogs are replaced by SweetAlert2 (`data-confirm` on forms, `public/js/dialogs.js`).

Muallam gets a small multi-instructor LMS next to the blog: any member can draft a course, an admin approves it, students enrol, and instructors teach through sections, lectures, materials, linked posts, activities and grading. It shares logins, the admin panel and the database with the blog, and stays separable: course code lives in `Course` namespaces, and its only links to the blog are `users` and nullable `post_id` columns.

## Decisions (agreed with the owner)

| Topic | Decision |
|---|---|
| Payments | Card payments by Stripe into Muallam's account (4 Dec 2026), with a commission and manual payouts to instructors; Stripe Connect may come later. The manual way stays: enrolments paid outside the site wait for the instructor (or an admin) to approve them. |
| Who can teach | Any member can draft a course. **An admin approves it** before it is listed publicly. |
| Minimum students not reached | The instructor can **move the start date** or **cancel** the course; enrolled students are notified either way. Refunds are handled by hand, outside the site. |
| Currency | **Multi-currency.** See the open question below about one price per course vs. several. |
| Course categories | Start with broad areas (changed 4 Dec 2026 from five topic-sized ones): Programming & Software, Cloud & Infrastructure, Data & AI, Quran & Islamic Studies, Languages, Personal & Professional Skills. Instructors can suggest a new category; **an admin approves it** before it can be used. |
| Database design | The owner's 8-table design, with the changes below. |
| Order | First the member-area redesign (Sneat look), then the Courses phases. |

## Review of the proposed tables

The design is sound. Changes I recommend, mostly to match this project's rules (`CLAUDE.md`, `docs/database.md`) and the agreed decisions:

1. **No MySQL `ENUM`.** Project rule: status columns are `varchar` checked by PHP backed enums (`App\Enums\...`), so new values need no migration. Applies to `courses.status`, `course_enrollments.status`, `activity_submissions.status`.
2. **Admin approval needs its own states.** `courses.status`: `draft` → `pending_review` → `enrolling` → `in_progress` → `completed`, plus `cancelled` (minimum not reached) and `archived`. Add `approved_at`, `approved_by` (FK users, null on delete) and `review_note` (why an admin sent it back). Add `is_featured` (boolean), since admins can feature courses.
3. **Suggested categories.** `course_categories` gets `is_active` **default false** for suggestions (admin-created ones are saved active), `suggested_by` (FK users, nullable, null on delete), `description` (nullable) and `sort_order`.
4. **Private files, never on the public disk.** Lecture materials, activity attachments, payment proofs and student submissions are paid or personal. Store them on a private disk (`storage/app/private/courses/...`) and stream them through a controller that checks the policy. The proposal put payment proofs and submissions in `storage/app/public`, where anyone with the link could download them.
5. **Keep the original file name.** Add `original_name` and `mime_type` to `lecture_materials` and `activity_submissions`, and `attachment_name` to `course_activities`, so downloads keep their real names.
6. **Links as materials.** `lecture_materials`: make `file_path` nullable and add `url` (string 500, nullable), so a material can be a file *or* a link (slides on Google Drive, a GitHub repository). `file_type` then becomes `kind`: `file` or `link`.
7. **Enrolments.** Add `currency` (char 3) next to `fee_paid`; `payment_proof_path` (private, nullable) for the receipt image; `approved_by`; `note` (reason for rejection); and an index on (`user_id`, `status`). Add status `cancelled` (course cancelled) beside `pending`, `approved`, `rejected`, `dropped`.
8. **Activities.** Add `sort_order` and `is_published` (instructors prepare activities before showing them). `due_date` → `due_at` (timestamp, stored in UTC and shown in each reader's time zone, like post times).
9. **Submissions.** Add `graded_by` (FK users, null on delete). One row per student per activity (the unique index stays); resubmitting updates it and keeps `submitted_at` current.
10. **Sizes and indexes.** `courses.slug` string 220 like `posts.slug`; `currency` char(3) ISO 4217 code (`PKR`, `USD`, `CNY`); indexes on `courses (status, start_date)`, `courses.instructor_id`, `course_lectures (course_section_id, sort_order)`, `course_sections (course_id, sort_order)`.
11. **Linked posts are the instructor's own.** `post_id` stays nullable with null-on-delete. The rule that an instructor can link only their own posts (admins: any) is checked in the form request, not the database.

## Open question

- **One price per course, or a price per currency?** With one `currency` column, a course is priced in a single currency (for example USD) and every student sees that price. If a course should show PKR 5,000 to one student and USD 20 to another, prices move to a small `course_prices` table (`course_id`, `currency`, `amount`). Recommendation: one currency per course now; add `course_prices` together with payments later.

## Notes on the step-by-step prompts

- There is no `layouts.zenblog` or `layouts.admin`: public and student pages extend `layouts.app` / `layouts.member`, admin pages extend `admin.layouts.app`.
- There is no `tags` table. Blog models stay in `App\Models` (no `Blog` namespace); course models go in `App\Models\Course`, and course controllers in `App\Http\Controllers\Course` and `App\Http\Controllers\Admin`.
- Use `$user->isAdmin()` rather than comparing `role` strings.
- `PostPolicy::view()` gains one rule: a signed-in student with an `approved` enrolment in a course that links the post (through a lecture or an activity) may read it, even if it is private or restricted. Add indexes on the `post_id` columns so this check stays cheap.
- File uploads above the host's current limits (about 6 MB per upload) need `upload_max_filesize` / `post_max_size` raised in cPanel's PHP options before large PPTX or ZIP materials work.
- Background work runs "after response" (no queue worker on shared hosting), as the view log does.

## Phases

Each phase: branch from `Dev`, tests, a dev zip, owner checks dev.muallam.com, then live.

1. **Tables, models and categories**: all migrations (reviewed design), models in `App\Models\Course`, enums, factories, the five starting categories, Admin > Course categories (approve suggestions), `docs/database.md` updated.
2. **Courses and catalogue**: instructor studio (create, edit, submit for review), admin review queue (approve, send back, feature, archive), public course list and course page.
3. **Syllabus**: sections and lectures (reorder), private materials and links, meeting links, linked posts, free preview lectures.
4. **Enrolment and classroom**: enrol (free: approved at once; paid: pending), instructor approves or rejects, minimum-students handling (move the date or cancel, with notifications), "My learning", the classroom view, linked private/restricted posts readable by approved students.
5. **Activities and grading**: activities with due dates, submissions (text or private file), late handling, grading with marks and feedback, gradebook.
6. **Self-paced courses** (agreed 4 Dec 2026; all built 4 Dec 2026), in this order:
   - A. Self-paced type, lesson videos and progress, PDF watermark, SweetAlert2 dialogs. **Built.**
   - B. Online payments (Stripe) and promo codes for paid courses. **Built.** Muallam's Stripe account collects card payments (Stripe Checkout through the REST API, no SDK); the student is enrolled when Stripe confirms (return page or webhook). Muallam keeps `MUALLAM_COURSE_COMMISSION_PERCENT`; the rest is owed to the instructor and paid out by hand (Admin > Payments, "Mark as paid out"). The manual way (payment instructions, receipt, approval) stays next to card payments. Instructors make promo codes (percent or amount off, use limit, start/end, share link `?promo=CODE`, or a public sale); 100% off enrols at once. Settings: `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`; webhook endpoint `/stripe/webhook` with checkout.session.completed, checkout.session.async_payment_succeeded, checkout.session.expired. Refunds are made in the Stripe dashboard and are not yet reflected on the site.
   - C. Quizzes per section and a final quiz, required or optional, with a pass mark (default 60%, set per course); instructor-led courses can use them too. **Built.** Questions have one right answer or several (tick all that apply), points, and an optional explanation; marking is all or nothing per question. Quizzes can have a time limit (checked on the server, 2 minutes' grace; answers sent later count as unanswered; the page sends them when time runs out), an attempt limit and shuffled questions. Students see right and wrong after each attempt; the right answers only once they pass or run out of attempts. Instructors build quizzes under the Quizzes tab and see each student's best result.
   - D. Completion and certificates (FPDF, a public check page `/certificates/{code}`). **Built.** Self-paced: a student finishes once every lesson is marked as done and every published required quiz is passed. Instructor-led: when the instructor marks the course completed, students who passed the required quizzes finish (later passers finish at once); the instructor can also mark any student as finished or withdraw a completion on the Students page. Finishing issues a certificate when the course's "Give certificates" switch is on (default). The certificate is a landscape A4 PDF with the student's name, course, instructor, date and ID; anyone can check it at `/certificates/{code}`. Withdrawn certificates show as no longer valid. FPDF's built-in fonts cover Western European letters only, so names in other scripts are not printed correctly yet. A closed self-paced course now shows as "Closed to new students" and stays under Current courses until the student finishes.
   - E. Course updates: "Last updated" and what's-new notes. **Built.** Adding, changing or removing sections, lessons, materials, quizzes, questions or activities sets `courses.content_updated_at`, shown as "Last updated" (month and year) on self-paced course pages; edits to the course details don't count. Instructors post "What's new" notes under the Updates tab (title and text, edit, delete); posting can notify the enrolled students. Notes show on the course page (latest 5) and in the classroom sidebar (latest 3), newest open.
7. **Locked details, reviews and Q&A** (4 Dec 2026). **Built.**
   - Once approved, a course's main details (format, title, code, category, summary, description, cover image, price) are locked for its instructor; dates, limits, joining, pass mark, certificates, syllabus, quizzes, activities and updates stay editable. The instructor proposes new values with a reason ("Request a change"); the course keeps its details until an admin approves (applied at once) or turns it down with a note under Admin > Course changes. Admins can still edit the details directly.
   - Reviews: approved students who have started rate the course 1–5 stars with an optional comment (one each, editable); the instructor replies once in public; admins hide reviews. The average shows on the course page and course cards.
   - Q&A: in the classroom, students ask questions (optionally about a lesson); everyone in the course reads and replies. A question counts as answered once the instructor or an admin replies. The instructor is notified of new questions, the asker of replies.
8. **Later**: per-currency prices, `study.muallam.com` (needs separate session cookie names for dev and live first, because `SESSION_DOMAIN=.muallam.com` would also cover dev.muallam.com).
