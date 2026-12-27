@extends('layouts.member')

@section('title', $course->title)

@section('page_actions')
    <a href="{{ route('courses.show', $course) }}" class="btn btn-link text-secondary"><i class="bi bi-eye me-1"></i>Course page</a>
    <a href="{{ route('instructor.courses.index') }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-arrow-left me-1"></i>Back to my courses</a>
@endsection

@section('member_content')
    @include('courses.instructor.partials.tabs', ['course' => $course])

    @php
        $entryErrors = $errors->getBag('entry');
        $joined = $entries->whereNotNull('user_id')->count();
        $dropped = $entries->filter->isDropped()->count();
    @endphp

    <p class="text-secondary mb-4">
        The class list from the university. Students are on it before they sign up; when someone joins the course with
        an email on the list, or a university email that starts with their roll number (bitf23m001@pucit.edu.pk), they are matched to their row. Attendance and result sheets follow this list and its roll numbers.
    </p>

    @if (session('importErrors'))
        <div class="alert alert-warning small" data-import-errors>
            <div class="fw-semibold mb-1">Some lines were skipped:</div>
            <ul class="mb-0">
                @foreach (session('importErrors') as $importError)
                    <li>{{ $importError }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($canEdit)
        <div class="row g-4 mb-4">
            <div class="col-lg-6">
                <div class="card h-100" data-roster-import>
                    <div class="card-header"><h3 class="card-title mb-0">Import the class list</h3></div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('instructor.courses.roster.import', $course) }}" enctype="multipart/form-data">
                            @csrf
                            <label for="roster-file" class="form-label fw-semibold">CSV file</label>
                            <input type="file" id="roster-file" name="file" accept=".csv,text/csv,text/plain" required
                                   @class(['form-control', 'is-invalid' => $errors->getBag('import')->has('file')])>
                            <div class="field-error">{{ $errors->getBag('import')->first('file') }}</div>
                            <div class="option-help">
                                Columns with the headings <strong>Roll No</strong>, <strong>Name</strong> and <strong>Email</strong> (other columns such as Sr. No. are ignored).
                                From Excel: File &gt; Save As &gt; CSV. Importing again updates names and emails by roll number.
                            </div>
                            <button type="submit" class="btn btn-accent mt-3"><i class="bi bi-upload me-1"></i>Import</button>
                        </form>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="card h-100" data-roster-settings>
                    <div class="card-header"><h3 class="card-title mb-0">Who can join</h3></div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('instructor.courses.roster.settings', $course) }}">
                            @csrf
                            @method('PUT')
                            <label for="join_email_domain" class="form-label fw-semibold">University email domain <span class="text-secondary fw-normal">(optional)</span></label>
                            <div class="input-group">
                                <span class="input-group-text">@</span>
                                <input type="text" id="join_email_domain" name="join_email_domain" maxlength="100" value="{{ old('join_email_domain', $course->join_email_domain) }}"
                                       @class(['form-control', 'is-invalid' => $errors->getBag('settings')->has('join_email_domain')]) placeholder="e.g. pucit.edu.pk">
                            </div>
                            <div class="field-error">{{ $errors->getBag('settings')->first('join_email_domain') }}</div>
                            <div class="option-help">Only members with an email at this domain (or its subdomains) can join. They are shown this course on their dashboard and after they verify their email{{ $course->isInviteOnly() ? ', with the join code filled in' : '' }}.</div>
                            <div class="form-check form-switch mt-3">
                                <input class="form-check-input" type="checkbox" role="switch" id="roster_only" name="roster_only" value="1" @checked(old('roster_only', $course->roster_only))>
                                <label class="form-check-label" for="roster_only">Only students on the roster can join</label>
                            </div>
                            <div class="option-help">Their account email must be on the roster, or be a university email that starts with a roll number on it.</div>
                            <button type="submit" class="btn btn-outline-accent mt-3">Save</button>
                        </form>
                        @if ($course->isInviteOnly())
                            <div class="small text-secondary mt-3">Send students the join link from the <a href="{{ route('instructor.courses.students', $course) }}">Students</a> tab.</div>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        @php($memberErrors = $errors->getBag('member'))
        <details class="card mb-4" data-add-member @if ($memberErrors->any()) open @endif>
            <summary class="card-header"><span class="h6"><i class="bi bi-person-plus me-1"></i>Add someone who has a Muallam account</span></summary>
            <div class="card-body">
                <form method="POST" action="{{ route('instructor.courses.roster.members', $course) }}" class="row g-3 align-items-start">
                    @csrf
                    <div class="col-sm-6">
                        <label for="member_email" class="form-label fw-semibold">Account email</label>
                        <input type="email" id="member_email" name="member_email" maxlength="255" required value="{{ old('member_email') }}"
                               @class(['form-control', 'is-invalid' => $memberErrors->has('member_email')])>
                        <div class="field-error">{{ $memberErrors->first('member_email') }}</div>
                    </div>
                    <div class="col-sm-4">
                        <label for="member_roll_number" class="form-label fw-semibold">Roll No <span class="text-secondary fw-normal">(optional)</span></label>
                        <input type="text" id="member_roll_number" name="member_roll_number" maxlength="{{ \App\Models\Course\CourseRosterEntry::ROLL_NUMBER_MAX }}" value="{{ old('member_roll_number') }}"
                               @class(['form-control', 'is-invalid' => $memberErrors->has('member_roll_number')]) placeholder="e.g. TEST001">
                        <div class="field-error">{{ $memberErrors->first('member_roll_number') }}</div>
                    </div>
                    <div class="col-12">
                        <div class="option-help mt-0">
                            They join at once, without the join code. With a roll number they also get a row on the roster, which attendance needs.
                            To see the class as a student, add your own second account as TEST001; its row also shows on the attendance and result sheets until you remove it.
                        </div>
                        <button type="submit" class="btn btn-accent mt-3">Add to the class</button>
                    </div>
                </form>
            </div>
        </details>

        <div class="card mb-4" id="entry-form" x-data="{ open: @js($editing !== null || $entryErrors->any()) }">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h3 class="card-title mb-0">{{ $editing ? 'Edit '.$editing->roll_number : 'Add a student' }}</h3>
                @if ($editing)
                    <a href="{{ route('instructor.courses.roster', $course) }}" class="small">Cancel</a>
                @else
                    <button type="button" class="btn btn-sm btn-outline-accent" x-show="!open" @click="open = true"><i class="bi bi-plus-lg me-1"></i>Add a student</button>
                @endif
            </div>
            <div class="card-body" x-show="open" @unless ($editing !== null || $entryErrors->any()) x-cloak @endunless>
                <form method="POST" action="{{ $editing ? route('instructor.courses.roster.update', [$course, $editing]) : route('instructor.courses.roster.store', $course) }}" class="row g-3 align-items-start">
                    @csrf
                    @if ($editing)
                        @method('PUT')
                    @endif
                    <div class="col-sm-3">
                        <label for="roll_number" class="form-label fw-semibold">Roll No</label>
                        <input type="text" id="roll_number" name="roll_number" maxlength="{{ \App\Models\Course\CourseRosterEntry::ROLL_NUMBER_MAX }}" value="{{ old('roll_number', $editing?->roll_number) }}"
                               @class(['form-control', 'is-invalid' => $entryErrors->has('roll_number')]) placeholder="e.g. BITF23M001">
                        <div class="field-error">{{ $entryErrors->first('roll_number') }}</div>
                    </div>
                    <div class="col-sm-4">
                        <label for="name" class="form-label fw-semibold">Name</label>
                        <input type="text" id="name" name="name" maxlength="{{ \App\Models\Course\CourseRosterEntry::NAME_MAX }}" value="{{ old('name', $editing?->name) }}"
                               @class(['form-control', 'is-invalid' => $entryErrors->has('name')])>
                        <div class="field-error">{{ $entryErrors->first('name') }}</div>
                    </div>
                    <div class="col-sm-5">
                        <label for="email" class="form-label fw-semibold">Email <span class="text-secondary fw-normal">(optional)</span></label>
                        <input type="email" id="email" name="email" maxlength="255" value="{{ old('email', $editing?->email) }}"
                               @class(['form-control', 'is-invalid' => $entryErrors->has('email')])>
                        <div class="field-error">{{ $entryErrors->first('email') }}</div>
                    </div>
                    <div class="col-12">
                        <button type="submit" class="btn btn-accent">{{ $editing ? 'Save' : 'Add to roster' }}</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    @if ($notOnRoster->isNotEmpty())
        <div class="card mb-4 border-warning" data-not-on-roster>
            <div class="card-header">
                <h3 class="card-title mb-0">Joined but not matched ({{ $notOnRoster->count() }})</h3>
                <div class="small text-secondary mt-1">Neither the email these members joined with nor its roll number is on the roster. Tell us which roll number each one is, or add them if they aren't on the university list.</div>
            </div>
            <ul class="list-group list-group-flush">
                @foreach ($notOnRoster as $enrollment)
                    <li class="list-group-item" data-unmatched="{{ $enrollment->user_id }}">
                        <div class="fw-semibold">{{ $enrollment->user->name }} <span class="small text-secondary fw-normal">{{ $enrollment->user->email }}</span></div>
                        @if ($canEdit)
                            <div class="d-flex flex-wrap gap-3 mt-2">
                                @if ($unmatchedEntries->isNotEmpty())
                                    <form method="POST" action="{{ route('instructor.courses.roster.match', $course) }}" class="d-flex flex-wrap align-items-center gap-2">
                                        @csrf
                                        <input type="hidden" name="user_id" value="{{ $enrollment->user_id }}">
                                        <label class="small" for="match-{{ $enrollment->id }}">This is</label>
                                        <select id="match-{{ $enrollment->id }}" name="roster_entry_id" class="form-select form-select-sm" style="width: 18rem" required>
                                            <option value="">Choose a roll number</option>
                                            @foreach ($unmatchedEntries as $candidate)
                                                <option value="{{ $candidate->id }}" @selected(($suggestions[$enrollment->user_id] ?? null) === $candidate->id)>{{ $candidate->roll_number }} · {{ $candidate->name }}</option>
                                            @endforeach
                                        </select>
                                        <button type="submit" class="btn btn-sm btn-accent">Match</button>
                                    </form>
                                    <span class="small text-secondary align-self-center">or</span>
                                @endif
                                <form method="POST" action="{{ route('instructor.courses.roster.store', $course) }}" class="d-flex flex-wrap align-items-center gap-2">
                                    @csrf
                                    <input type="hidden" name="user_id" value="{{ $enrollment->user_id }}">
                                    <input type="hidden" name="name" value="{{ $enrollment->user->name }}">
                                    <input type="hidden" name="email" value="{{ $enrollment->user->email }}">
                                    <label class="visually-hidden" for="add-roll-{{ $enrollment->id }}">Roll number of {{ $enrollment->user->name }}</label>
                                    <input type="text" id="add-roll-{{ $enrollment->id }}" name="roll_number" class="form-control form-control-sm" style="width: 9rem" placeholder="Roll No" required>
                                    <button type="submit" class="btn btn-sm btn-outline-accent">Add to roster</button>
                                </form>
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card" data-roster>
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <h3 class="card-title mb-0 me-auto">Roster</h3>
            <span class="small text-secondary">{{ $entries->count() }} students · {{ $joined }} joined{{ $dropped ? ' · '.$dropped.' dropped' : '' }}</span>
        </div>
        @if ($entries->isEmpty())
            <div class="card-body text-secondary">No students yet. Import the university's class list or add students one by one.</div>
        @else
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th scope="col">Sr.</th>
                            <th scope="col">Roll No</th>
                            <th scope="col">Name</th>
                            <th scope="col">Status</th>
                            @if ($canEdit)
                                <th scope="col" class="text-end"><span class="visually-hidden">Actions</span></th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($entries as $entry)
                            <tr @class(['row-dropped' => $entry->isDropped()]) id="{{ \App\Http\Controllers\Course\InstructorRosterController::rowAnchor($entry) }}" style="scroll-margin-top: 6rem" data-roster-entry="{{ $entry->id }}">
                                <td>{{ $loop->iteration }}</td>
                                <td class="text-nowrap font-monospace small">{{ $entry->roll_number }}</td>
                                <td>
                                    {{ $entry->name }}
                                    @if ($entry->email)
                                        <div class="small text-secondary">{{ $entry->email }}</div>
                                    @endif
                                </td>
                                <td class="small">
                                    @if ($entry->isDropped())
                                        <span class="badge badge-dropped">Dropped {{ $entry->dropped_on->format('j M Y') }}</span>
                                        @if ($entry->drop_reason)
                                            <div>{{ $entry->drop_reason }}</div>
                                        @endif
                                    @elseif ($entry->user)
                                        <span class="badge bg-label-success"><i class="bi bi-check2 me-1"></i>Joined</span>
                                        @if ($entry->user->email !== $entry->email)
                                            <div class="text-secondary">as {{ $entry->user->name }} ({{ $entry->user->email }})</div>
                                        @endif
                                    @else
                                        <span class="badge bg-label-warning">Not joined</span>
                                    @endif
                                </td>
                                @if ($canEdit)
                                    <td class="text-end text-nowrap" x-data="{ dropping: false }">
                                        @if (! $entry->isDropped() && $entry->user && \App\Services\ViewAs::canView(auth()->user(), $entry->user))
                                            <form method="POST" action="{{ route('admin.users.view-as', $entry->user) }}" class="d-inline">
                                                @csrf
                                                <input type="hidden" name="course" value="{{ $course->id }}">
                                                <button type="submit" class="btn btn-sm btn-outline-secondary" title="See the class as this student"><i class="bi bi-eye me-1"></i>View as</button>
                                            </form>
                                        @endif
                                        @unless ($entry->isDropped())
                                            <a href="{{ route('instructor.courses.roster', [$course, 'edit' => $entry->id]) }}#entry-form" class="btn btn-sm btn-outline-secondary" aria-label="Edit {{ $entry->roll_number }}"><i class="bi bi-pencil"></i></a>
                                        @endunless
                                        @if ($entry->isDropped())
                                            <form method="POST" action="{{ route('instructor.courses.roster.restore', [$course, $entry]) }}" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-accent">Undo drop</button>
                                            </form>
                                        @else
                                            <button type="button" class="btn btn-sm btn-outline-danger" @click="dropping = !dropping">Drop</button>
                                        @endif
                                        <form method="POST" action="{{ route('instructor.courses.roster.destroy', [$course, $entry]) }}" class="d-inline"
                                              data-confirm="{{ 'Remove '.$entry->roll_number.' from the roster? Their attendance and marks on the roster go too. To keep them, use Drop instead.' }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Remove {{ $entry->roll_number }}"><i class="bi bi-trash"></i></button>
                                        </form>

                                        <form method="POST" action="{{ route('instructor.courses.roster.drop', [$course, $entry]) }}" class="text-start mt-2" x-show="dropping" x-cloak>
                                            @csrf
                                            <div class="d-flex flex-wrap gap-2 justify-content-end">
                                                <label class="visually-hidden" for="drop-on-{{ $entry->id }}">Dropped on</label>
                                                <input type="date" id="drop-on-{{ $entry->id }}" name="dropped_on" value="{{ now()->toDateString() }}" class="form-control form-control-sm" style="width: 10rem" required>
                                                <label class="visually-hidden" for="drop-reason-{{ $entry->id }}">Reason</label>
                                                <input type="text" id="drop-reason-{{ $entry->id }}" name="drop_reason" maxlength="255" class="form-control form-control-sm" style="width: 14rem" placeholder="Reason (optional)">
                                            </div>
                                            <div class="form-check d-flex justify-content-end gap-2 mt-1">
                                                <input class="form-check-input" type="checkbox" id="drop-remove-{{ $entry->id }}" name="remove_from_classroom" value="1" checked>
                                                <label class="form-check-label small" for="drop-remove-{{ $entry->id }}">Also take them out of the classroom</label>
                                            </div>
                                            <div class="text-end mt-1"><button type="submit" class="btn btn-sm btn-danger">Mark as dropped</button></div>
                                        </form>

                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
