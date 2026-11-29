<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** PUT /issues/{issue}/note  body: { internal_note: string|null } */
class SaveIssueNoteRequest extends FormRequest
{
    // the admin role middleware on the route already guards this
    public function authorize(): bool
    {
        return true; 
    }

    public function rules(): array
    {
        return [
            'internal_note' => ['present', 'nullable', 'string', 'max:2000'],
        ];
    }
}