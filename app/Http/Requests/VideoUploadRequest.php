<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/** One video file from the screens. What is inside it is checked by the compressor. */
class VideoUploadRequest extends FormRequest
{
    public const MAX_MEGABYTES = 50;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return ['video' => ['required', 'file', 'max:'.self::MAX_MEGABYTES * 1024]];
    }

    public function messages(): array
    {
        $large = 'This video is larger than '.self::MAX_MEGABYTES.' MB.';

        return [
            'video.required' => 'Choose a video first.',
            'video.file' => 'Choose a video first.',
            'video.max' => $large,
            // PHP itself stopped it: over the host's own limit, or cut off on the way.
            'video.uploaded' => 'The video didn\'t arrive. '.$large.' Or the connection dropped: try again.',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json(['error' => $validator->errors()->first()], 400));
    }
}
