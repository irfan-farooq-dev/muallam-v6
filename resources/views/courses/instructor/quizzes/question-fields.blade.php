{{--
    Fields of one quiz question (new and edit). Expects $formId, $question (may be new), $errorBag.
    Old input is only used for the form that failed ($formId matches old('form')).
--}}
@php
    $isThisForm = old('form') === $formId;
    $fieldError = fn (string $key): ?string => $isThisForm ? $errorBag->first($key) : null;
    $options = $isThisForm
        ? collect(old('options', []))->map(fn ($option) => ['id' => $option['id'] ?? null, 'text' => $option['text'] ?? '', 'correct' => filter_var($option['is_correct'] ?? false, FILTER_VALIDATE_BOOLEAN)])->values()
        : $question->options->map(fn ($option) => ['id' => $option->id, 'text' => $option->text, 'correct' => $option->is_correct])->values();
    $options = $options->isEmpty() ? collect(range(1, 4))->map(fn () => ['id' => null, 'text' => '', 'correct' => false]) : $options;
@endphp
<input type="hidden" name="form" value="{{ $formId }}">
<div class="row g-3" x-data="quizQuestion(@js(['type' => $isThisForm ? old('type', 'single') : ($question->type?->value ?? 'single'), 'options' => $options->all(), 'max' => \App\Http\Requests\Course\SaveQuizQuestionRequest::MAX_OPTIONS]))">
    <div class="col-12">
        <label class="form-label small fw-semibold" for="{{ $formId }}-prompt">Question</label>
        <textarea id="{{ $formId }}-prompt" name="prompt" rows="2" maxlength="2000" required
                  @class(['form-control', 'is-invalid' => $fieldError('prompt')]) placeholder="e.g. Which key uniquely identifies a row?">{{ $isThisForm ? old('prompt') : $question->prompt }}</textarea>
        <div class="field-error">{{ $fieldError('prompt') }}</div>
    </div>
    <div class="col-sm-8">
        <label class="form-label small fw-semibold" for="{{ $formId }}-type">Answers</label>
        <select id="{{ $formId }}-type" name="type" class="form-select form-select-sm" x-model="type" @change="fixSingle()">
            @foreach (\App\Enums\Course\QuestionType::cases() as $type)
                <option value="{{ $type->value }}">{{ $type->label() }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-sm-4">
        <label class="form-label small fw-semibold" for="{{ $formId }}-points">Points</label>
        <input type="number" id="{{ $formId }}-points" name="points" min="1" max="100" value="{{ $isThisForm ? old('points', 1) : ($question->points ?? 1) }}"
               @class(['form-control form-control-sm', 'is-invalid' => $fieldError('points')])>
    </div>
    <div class="col-12">
        <div class="small text-secondary mb-2" x-text="type === 'single' ? 'Tick the one right answer.' : 'Tick every right answer; students must tick exactly these.'"></div>
        <template x-for="(option, index) in options" :key="index">
            <div class="d-flex align-items-center gap-2 mb-2 quiz-option-row">
                <input type="hidden" :name="`options[${index}][id]`" :value="option.id ?? ''">
                <input type="hidden" :name="`options[${index}][is_correct]`" :value="option.correct ? 1 : 0">
                <button type="button" class="btn btn-sm quiz-correct-toggle" :class="option.correct ? 'btn-success' : 'btn-outline-secondary'"
                        @click="toggle(index)" :aria-pressed="option.correct" :title="option.correct ? 'Right answer' : 'Mark as right'">
                    <i class="bi" :class="option.correct ? 'bi-check-lg' : (type === 'single' ? 'bi-circle' : 'bi-square')"></i>
                </button>
                <input type="text" class="form-control form-control-sm" maxlength="500" :name="`options[${index}][text]`" x-model="option.text"
                       :placeholder="`Option ${index + 1}`" :aria-label="`Option ${index + 1}`">
                <button type="button" class="btn btn-sm btn-link text-secondary" @click="remove(index)" x-show="options.length > 2" :aria-label="`Remove option ${index + 1}`">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>
        </template>
        <button type="button" class="btn btn-sm btn-link px-0" @click="add()" x-show="options.length < max"><i class="bi bi-plus-lg me-1"></i>Add an option</button>
        <div class="field-error">{{ $fieldError('options') ?: $fieldError('options.0.text') }}</div>
    </div>
    <div class="col-12">
        <label class="form-label small fw-semibold" for="{{ $formId }}-explanation">Explanation <span class="text-secondary fw-normal">(optional, shown after answering)</span></label>
        <textarea id="{{ $formId }}-explanation" name="explanation" rows="2" maxlength="2000" class="form-control form-control-sm"
                  placeholder="Why the right answer is right.">{{ $isThisForm ? old('explanation') : $question->explanation }}</textarea>
    </div>
</div>
