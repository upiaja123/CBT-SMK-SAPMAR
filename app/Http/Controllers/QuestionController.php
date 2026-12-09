<?php

namespace App\Http\Controllers;

use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\QuestionVersion;
use App\Models\QuestionOption;
use App\Models\AuditLog;
use App\Services\WordQuestionImporterService;
use App\Support\HtmlSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class QuestionController extends Controller
{
    public function create(QuestionBank $questionBank): View
    {
        $this->authorize('create', Question::class);
        $this->authorize('view', $questionBank);
        
        return view('questions.form', compact('questionBank'));
    }

    public function edit(Question $question): View
    {
        $this->authorize('update', $question);
        
        // Eager load the current version and its options
        $question->load('currentVersion.options');
        $questionBank = $question->questionBank;
        
        return view('questions.form', compact('question', 'questionBank'));
    }

    public function preview(Question $question): View
    {
        $this->authorize('view', $question);
        $question->load('currentVersion.options');
        return view('questions.preview', compact('question'));
    }

    public function history(Question $question): View
    {
        $this->authorize('view', $question);
        $question->load('versions.options');
        return view('questions.history', compact('question'));
    }

    public function store(Request $request, QuestionBank $questionBank)
    {
        $this->authorize('create', Question::class);
        $this->authorize('view', $questionBank);

        $maxOptions = (int) config('security.bulk_limits.max_question_options', 15);
        $maxPairs = (int) config('security.bulk_limits.max_matching_pairs', 20);

        $validated = $request->validate([
            'type' => 'required|in:multiple_choice,complex_multiple_choice,true_false,matching,short_answer,essay',
            'cognitive_level' => 'nullable|string|max:100',
            'difficulty' => 'nullable|string|max:50',
            'topic' => 'nullable|string|max:255',
            'competency' => 'nullable|string|max:255',
            'content' => 'required|string|max:65000',
            'options' => "nullable|array|max:{$maxOptions}",
            'options.*.content' => 'nullable|string|max:20000',
            'options.*.is_correct' => 'boolean',
            'options.*.order' => 'integer',
            'options.*.weight' => 'numeric|min:0|max:100',
            'scoring_metadata' => 'nullable|array',
            'scoring_metadata.pairs' => "nullable|array|max:{$maxPairs}",
        ]);

        $validated['content'] = HtmlSanitizer::clean($validated['content']);
        if (isset($validated['options'])) {
            foreach ($validated['options'] as &$optItem) {
                if (isset($optItem['content'])) {
                    $optItem['content'] = HtmlSanitizer::clean($optItem['content']);
                }
            }
            unset($optItem);
        }
        if (isset($validated['scoring_metadata']['pairs']) && is_array($validated['scoring_metadata']['pairs'])) {
            foreach ($validated['scoring_metadata']['pairs'] as &$pairItem) {
                if (isset($pairItem['left'])) {
                    $pairItem['left'] = HtmlSanitizer::clean((string) $pairItem['left']);
                }
                if (isset($pairItem['right'])) {
                    $pairItem['right'] = HtmlSanitizer::clean((string) $pairItem['right']);
                }
            }
            unset($pairItem);
        }

        $question = DB::transaction(function () use ($validated, $questionBank, $request) {
            $question = Question::create([
                'question_bank_id' => $questionBank->id,
                'status' => 'DRAFT',
                'created_by' => auth()->id(),
            ]);

            $version = QuestionVersion::create([
                'question_id' => $question->id,
                'version' => 1,
                'type' => $validated['type'],
                'cognitive_level' => $validated['cognitive_level'] ?? null,
                'difficulty' => $validated['difficulty'] ?? null,
                'topic' => $validated['topic'] ?? null,
                'competency' => $validated['competency'] ?? null,
                'content' => $validated['content'],
                'scoring_metadata' => $validated['scoring_metadata'] ?? null,
                'created_by' => auth()->id(),
            ]);

            $question->update(['current_version_id' => $version->id]);

            if (isset($validated['options'])) {
                foreach ($validated['options'] as $option) {
                    QuestionOption::create([
                        'question_version_id' => $version->id,
                        'content' => $option['content'] ?? null,
                        'is_correct' => $option['is_correct'] ?? false,
                        'order' => $option['order'] ?? 0,
                        'weight' => $option['weight'] ?? 0,
                    ]);
                }
            }

            if (!empty($request->media_ids) && is_array($request->media_ids)) {
                \App\Models\Media::whereIn('id', $request->media_ids)
                    ->where('created_by', auth()->id())
                    ->update([
                        'mediable_id' => $version->id,
                        'mediable_type' => QuestionVersion::class,
                    ]);
            }

            return $question;
        });

        AuditLog::record('question.create', $question, null, $question->toArray(), 'success', 'Soal baru dibuat');

        return response()->json(['message' => 'Soal berhasil dibuat.', 'question' => $question]);
    }

    public function update(Request $request, Question $question)
    {
        $this->authorize('update', $question);

        $maxOptions = (int) config('security.bulk_limits.max_question_options', 15);
        $maxPairs = (int) config('security.bulk_limits.max_matching_pairs', 20);

        $validated = $request->validate([
            'type' => 'required|in:multiple_choice,complex_multiple_choice,true_false,matching,short_answer,essay',
            'cognitive_level' => 'nullable|string|max:100',
            'difficulty' => 'nullable|string|max:50',
            'topic' => 'nullable|string|max:255',
            'competency' => 'nullable|string|max:255',
            'content' => 'required|string|max:65000',
            'options' => "nullable|array|max:{$maxOptions}",
            'options.*.content' => 'nullable|string|max:20000',
            'options.*.is_correct' => 'boolean',
            'options.*.order' => 'integer',
            'options.*.weight' => 'numeric|min:0|max:100',
            'scoring_metadata' => 'nullable|array',
            'scoring_metadata.pairs' => "nullable|array|max:{$maxPairs}",
        ]);

        $validated['content'] = HtmlSanitizer::clean($validated['content']);
        if (isset($validated['options'])) {
            foreach ($validated['options'] as &$optItem) {
                if (isset($optItem['content'])) {
                    $optItem['content'] = HtmlSanitizer::clean($optItem['content']);
                }
            }
            unset($optItem);
        }
        if (isset($validated['scoring_metadata']['pairs']) && is_array($validated['scoring_metadata']['pairs'])) {
            foreach ($validated['scoring_metadata']['pairs'] as &$pairItem) {
                if (isset($pairItem['left'])) {
                    $pairItem['left'] = HtmlSanitizer::clean((string) $pairItem['left']);
                }
                if (isset($pairItem['right'])) {
                    $pairItem['right'] = HtmlSanitizer::clean((string) $pairItem['right']);
                }
            }
            unset($pairItem);
        }

        $newVersion = DB::transaction(function () use ($validated, $question, $request) {
            $currentVersion = $question->currentVersion;
            $nextVersionNumber = $currentVersion ? $currentVersion->version + 1 : 1;

            $version = QuestionVersion::create([
                'question_id' => $question->id,
                'version' => $nextVersionNumber,
                'type' => $validated['type'],
                'cognitive_level' => $validated['cognitive_level'] ?? null,
                'difficulty' => $validated['difficulty'] ?? null,
                'topic' => $validated['topic'] ?? null,
                'competency' => $validated['competency'] ?? null,
                'content' => $validated['content'],
                'scoring_metadata' => $validated['scoring_metadata'] ?? null,
                'created_by' => auth()->id(),
            ]);

            $question->update(['current_version_id' => $version->id]);

            if (isset($validated['options'])) {
                foreach ($validated['options'] as $option) {
                    QuestionOption::create([
                        'question_version_id' => $version->id,
                        'content' => $option['content'] ?? null,
                        'is_correct' => $option['is_correct'] ?? false,
                        'order' => $option['order'] ?? 0,
                        'weight' => $option['weight'] ?? 0,
                    ]);
                }
            }

            // Bind new uploaded media to the new version
            if (!empty($request->media_ids) && is_array($request->media_ids)) {
                \App\Models\Media::whereIn('id', $request->media_ids)
                    ->where('created_by', auth()->id())
                    ->update([
                        'mediable_id' => $version->id,
                        'mediable_type' => QuestionVersion::class,
                    ]);
            }

            // Also copy existing media from previous version to the new version
            if ($currentVersion) {
                foreach ($currentVersion->media as $oldMedia) {
                    // Only copy if it wasn't deleted (for now we just duplicate the media record to bind to new version,
                    // but wait, media file is physical. Duplicating the record is safe).
                    // Or we just re-bind the old media if it's not a strict history snapshot,
                    // but history snapshot requires old version to keep its media!
                    // So we must duplicate the Media record.
                    $newMedia = $oldMedia->replicate();
                    $newMedia->mediable_id = $version->id;
                    $newMedia->created_at = now();
                    $newMedia->updated_at = now();
                    $newMedia->save();
                }
            }

            return $version;
        });

        AuditLog::record('question.update', $question, null, $newVersion->toArray(), 'success', 'Versi soal diperbarui');

        return response()->json(['message' => 'Soal berhasil diperbarui.', 'version' => $newVersion]);
    }

    public function publish(Question $question)
    {
        $this->authorize('publish', $question);

        $oldStatus = $question->status;
        $question->update(['status' => 'PUBLISHED']);

        AuditLog::record('question.publish', $question, ['status' => $oldStatus], ['status' => 'PUBLISHED'], 'success', 'Soal di-publish');

        return back()->with('success', 'Soal berhasil di-publish.');
    }

    public function draft(Question $question)
    {
        $this->authorize('draft', $question);

        $oldStatus = $question->status;
        $question->update(['status' => 'DRAFT']);

        AuditLog::record('question.draft', $question, ['status' => $oldStatus], ['status' => 'DRAFT'], 'success', 'Status soal dikembalikan ke draft');

        return back()->with('success', 'Status soal berhasil dikembalikan ke Draft.');
    }

    public function destroy(Request $request, Question $question)
    {
        $this->authorize('delete', $question);

        $question->update(['status' => 'ARCHIVED']);

        AuditLog::record('question.archive', $question, null, ['status' => 'ARCHIVED'], 'success', 'Soal diarsipkan');

        if ($request->wantsJson()) {
            return response()->json(['message' => 'Soal berhasil diarsipkan.']);
        }

        return back()->with('success', 'Soal berhasil diarsipkan.');
    }

    public function forceDestroy(Request $request, Question $question)
    {
        $this->authorize('forceDelete', $question);

        DB::transaction(function () use ($question) {
            // Unbind media first
            foreach ($question->versions as $version) {
                \App\Models\Media::where('mediable_type', QuestionVersion::class)
                    ->where('mediable_id', $version->id)
                    ->update(['mediable_id' => null, 'mediable_type' => null]);
            }
            
            $question->forceDelete();
        });

        AuditLog::record('question.force_delete', $question, $question->toArray(), null, 'success', 'Soal dihapus permanen oleh Super Admin');

        if ($request->wantsJson()) {
            return response()->json(['message' => 'Soal berhasil dihapus permanen.']);
        }

        return back()->with('success', 'Soal berhasil dihapus permanen.');
    }

    public function downloadWordTemplate(QuestionBank $questionBank, WordQuestionImporterService $importer)
    {
        $this->authorize('view', $questionBank);
        $questionBank->loadMissing('subject');

        $docxPath = $importer->generateTemplateDocx($questionBank);
        $safeSlug = \Illuminate\Support\Str::slug($questionBank->name ?: 'bank-soal');
        $fileName = "Template_Soal_PG_{$safeSlug}.docx";

        return response()->download($docxPath, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ])->deleteFileAfterSend(true);
    }

    public function importWord(Request $request, QuestionBank $questionBank, WordQuestionImporterService $importer)
    {
        $this->authorize('create', Question::class);
        $this->authorize('update', $questionBank);

        $validated = $request->validate([
            'word_file' => [
                'required',
                'file',
                'max:5120',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if ($value instanceof \Illuminate\Http\UploadedFile) {
                        $ext = strtolower($value->getClientOriginalExtension());
                        if ($ext !== 'docx') {
                            $fail('Format file harus berupa Microsoft Word (.docx).');
                        }
                    }
                },
            ],
            'initial_status' => 'nullable|in:PUBLISHED,DRAFT',
        ]);

        try {
            $result = $importer->importIntoBank(
                $request->file('word_file')->getRealPath(),
                $questionBank,
                $request->user(),
                $validated['initial_status'] ?? 'PUBLISHED'
            );
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $statusLabel = $result['status'] === 'PUBLISHED' ? 'PUBLISHED (siap dipilih pada Ujian)' : 'DRAFT';

        return redirect()
            ->route('question_banks.show', $questionBank)
            ->with('success', "Berhasil mengimpor {$result['imported_count']} soal Pilihan Ganda dari file Word dengan status {$statusLabel}.");
    }

    public function publishAllDrafts(Request $request, QuestionBank $questionBank)
    {
        $this->authorize('update', $questionBank);

        $count = $questionBank->questions()
            ->where('status', 'DRAFT')
            ->update(['status' => 'PUBLISHED']);

        AuditLog::record(
            'question.bulk_publish',
            $questionBank,
            null,
            ['published_count' => $count],
            'success',
            "Publish massal {$count} soal draft pada bank soal"
        );

        return back()->with('success', "{$count} soal Draft berhasil di-publish dan siap digunakan pada ujian.");
    }
}
