<?php

namespace App\Http\Requests;

use App\Models\Issue;
use Illuminate\Foundation\Http\FormRequest;

class IssueIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'project_id' => ['sometimes', 'nullable', 'integer'],
            'card_id'    => ['sometimes', 'nullable', 'integer'],
            'status'     => ['sometimes', 'nullable', 'string', 'in:'.implode(',', Issue::STATUSES)],
            'reason'     => ['sometimes', 'nullable', 'string', 'in:slow_connection,unclear_interface,did_not_understand,other'],
            'page'       => ['sometimes', 'integer', 'min:1'],
            'per_page'   => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function filters(): array
    {
        return $this->safe()->only(['project_id', 'card_id', 'status', 'reason']);
    }

    public function perPage(): int
    {
        return (int) $this->validated('per_page', 15);
    }

    public function pageNumber(): int
    {
        return (int) $this->validated('page', 1);
    }
}