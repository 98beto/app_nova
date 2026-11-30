<?php

namespace App\Http\Requests;

use Illuminate\Http\UploadedFile;

class ResubmitApplicationRequest extends PublishApplicationRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'icon' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'screenshots' => ['nullable', 'array', 'size:4', 'list'],
        ];
    }

    /** @return array{name: string, description: string, category_id: int, minimum_age: int, price: numeric-string, icon: UploadedFile|null, screenshots: array<UploadedFile>|null} */
    public function resubmissionData(): array
    {
        return [
            'name' => $this->validated('name'),
            'description' => $this->validated('description'),
            'category_id' => $this->integer('category_id'),
            'minimum_age' => $this->integer('minimum_age'),
            'price' => $this->validated('price'),
            'icon' => $this->validated('icon'),
            'screenshots' => $this->validated('screenshots'),
        ];
    }
}
