<?php

namespace App\Http\Requests;

use App\Http\Requests\Tester\ProblemRequest;
use App\Models\Issue;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IssueIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // role:admin middleware
    }

    public function rules(): array
    {
        return [
            'project_id' => 'sometimes|integer',
            'card_id' => 'sometimes|integer',
            'status' => ['sometimes', Rule::in(Issue::STATUSES)],
            'reason' => ['sometimes', Rule::in(ProblemRequest::REASONS)],
            'page' => 'sometimes|integer|min:1',
            'per_page' => 'sometimes|integer|min:1|max:100',
        ];
    }

    public function filters(): array
    {
        return $this->safe()->only(['project_id', 'card_id', 'status', 'reason']);
    }

    public function pageNumber(): int
    {
        return (int) $this->validated('page', 1);
    }

    public function perPage(): int
    {
        return (int) $this->validated('per_page', config('results.per_page', 20));
    }
}