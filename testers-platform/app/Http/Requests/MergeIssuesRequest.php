<?php

namespace App\Http\Requests;

use App\Models\Issue;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class MergeIssuesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'duplicate_ids' => ['required', 'array', 'min:1', 'max:50'],
            'duplicate_ids.*' => ['integer', 'distinct', 'exists:issues,id'],
        ];
    }

    public function duplicateIds(): array
    {
        return array_map('intval', $this->validated('duplicate_ids', []));
    }

    public function after(): array
    {
        return [function (Validator $v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }

            $projectId = $this->route('project');
            $targetId = (int) $this->route('issue');

            $target = Issue::where('project_id', $projectId)
                ->find($targetId);

            if (! $target) {
                $v->errors()->add('issue', 'The target issue does not exist in this project.');

                return;
            }

            $ids = $this->duplicateIds();

            if (in_array($target->id, $ids, true)) {
                $v->errors()->add('duplicate_ids', 'An issue cannot be merged into itself.');
            } elseif ($target->merged_into_id !== null) {
                $v->errors()->add('duplicate_ids', 'The target issue is itself a duplicate.');
            } elseif (Issue::whereIn('id', $ids)
                ->where(function ($q) use ($projectId) {
                    $q->where('project_id', '!=', $projectId)
                        ->orWhereHas('duplicates');
                })
                ->exists()) {
                $v->errors()->add('duplicate_ids', 'Duplicates must be in the same project and must not have duplicates of their own.');
            }
        }];
    }
}
