<?php

namespace App\Http\Requests;

use App\Models\Issue;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** POST /issues/{issue}/merge  body: { duplicate_ids: int[] }. {issue} is the one that stays. */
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

            /** @var Issue $target */
            $target = $this->route('issue');
            $ids = array_map('intval', (array) $this->input('duplicate_ids'));

            if (in_array($target->id, $ids, true)) {
                $v->errors()->add('duplicate_ids', 'An issue cannot be merged into itself.');
            } elseif ($target->merged_into_id !== null) {
                $v->errors()->add('duplicate_ids', 'The target issue is itself a duplicate.');
            } elseif (Issue::whereIn('id', $ids)
                ->where(fn ($q) => $q->where('project_id', '!=', $target->project_id)->orWhereHas('duplicates'))
                ->exists()) {
                $v->errors()->add('duplicate_ids', 'Duplicates must be in the same project and must not have duplicates of their own.');
            }
        }];
    }
}