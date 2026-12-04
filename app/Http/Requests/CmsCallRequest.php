<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/** One call from the screens: {"args": [...]}. This checks the arguments are the right kind. */
class CmsCallRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->isJson()) {
            $this->stop('Expected JSON', 415);
        }
        json_decode($this->getContent());
        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->stop('Unreadable request.', 400);
        }
    }

    public function rules(): array
    {
        $id = ['required', 'string', 'max:16'];
        $word = ['required', 'string', 'max:16'];
        $name = ['nullable', 'string', 'max:255'];
        $text = ['nullable', 'string', 'max:10000'];

        return ['args' => ['present', 'array', 'list', 'max:4']] + match ($this->route('action')) {
            'saveWork' => [
                'args.0' => ['required', 'array'],
                'args.0.id' => ['nullable', 'string', 'max:16'],
                'args.0.title' => $name,
                'args.0.slug' => $name,
                'args.0.client' => $name,
                'args.0.year' => ['nullable', function ($attribute, $value, $fail) {
                    if (! is_scalar($value) || strlen((string) $value) > 255) {
                        $fail('The year must be a short text.');
                    }
                }],
                'args.0.info' => $text,
                'args.0.result' => $text,
                'args.0.link_url' => ['nullable', 'string', 'max:300'],
                'args.0.link_label' => $name,
                'args.0.cover' => $name,
                'args.0.status' => $name,
                'args.0.featured' => ['nullable', 'boolean'],
                'args.0.scope' => ['nullable', 'array', 'max:100'],
                'args.0.scope.*' => ['string', 'max:16'],
                'args.0.gallery' => ['nullable', 'array', 'max:100'],
                'args.0.gallery.*' => ['nullable', 'array'],
                'args.0.gallery.*.id' => ['nullable', 'string', 'max:16'],
                'args.0.gallery.*.image' => $name,
                'args.0.gallery.*.width' => $name,
            ],
            'deleteWork', 'deleteScope', 'deleteClient' => ['args.0' => $id],
            'moveWork', 'moveScope', 'moveClient', 'setScopeStatus' => ['args.0' => $id, 'args.1' => $word],
            'addScope' => ['args.0' => $name],
            'renameScope', 'renameClient', 'replaceClientLogo' => ['args.0' => $id, 'args.1' => $name],
            'addClient' => ['args.0' => $name, 'args.1' => $name],
            'uploadImage' => ['args.0' => $word, 'args.1' => $name, 'args.2' => ['required', 'string', 'max:64'], 'args.3' => ['nullable', 'string']],
            default => [],
        };
    }

    public function messages(): array
    {
        return ['max.string' => 'The :attribute is longer than :max characters.'];
    }

    public function attributes(): array
    {
        $names = ['args.0' => $this->route('action') === 'addScope' || $this->route('action') === 'addClient' ? 'name' : 'first value', 'args.1' => 'name'];
        foreach (['title', 'client', 'info', 'result', 'year', 'cover'] as $field) {
            $names["args.0.$field"] = $field;
        }
        $names['args.0.info'] = 'text about the work';
        $names['args.0.slug'] = 'web address';
        $names['args.0.link_url'] = 'website link';
        $names['args.0.link_label'] = 'button text';

        return $names;
    }

    protected function failedValidation(Validator $validator): void
    {
        $this->stop($validator->errors()->first(), 400);
    }

    private function stop(string $why, int $status): never
    {
        throw new HttpResponseException(response()->json(['error' => $why], $status));
    }
}
