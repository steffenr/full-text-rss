<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Infrastructure\Patterns\PatternValidator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Raw pattern text from the admin editor, validated line by line (unknown
 * directives, malformed lines, XPath that does not compile).
 */
final class PatternRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['content' => ['required', 'string', 'max:65536']];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(PatternValidator $patterns): array
    {
        return [
            function (Validator $validator) use ($patterns): void {
                $content = $this->input('content');

                if (! is_string($content) || $validator->errors()->has('content')) {
                    return;
                }

                foreach ($patterns->validate(str_replace("\r\n", "\n", $content)) as $error) {
                    $validator->errors()->add('content', $error);
                }
            },
        ];
    }

    public function content(): string
    {
        $content = $this->input('content');

        return is_string($content) ? $content : '';
    }
}
