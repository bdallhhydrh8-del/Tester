<?php

namespace App\Http\Requests;

use App\Enums\ProjectType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The role:admin middleware on the route does the real check
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('projects', 'name')],
            'type' => ['required', Rule::enum(ProjectType::class)],
            'link' => ['nullable', 'url:http,https', 'max:2048'],
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return ['name.unique' => 'يوجد مشروع بهذا الاسم من قبل (قد يكون مؤرشفًا). اختر اسمًا مختلفًا.'];
    }
}
