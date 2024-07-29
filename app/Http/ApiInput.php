<?php

namespace App\Http;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use JsonException;
use stdClass;

final class ApiInput
{
    public const PAGE_RULES = [
        'page' => ['sometimes', 'integer', 'between:1,10000'],
        'per_page' => ['sometimes', 'integer', 'between:1,100'],
    ];

    public static function body(Request $request, array $rules): array
    {
        abort_unless($request->isJson(), 415, 'Use application/json.');
        $content = $request->getContent();
        abort_if(strlen($content) > 65536, 413, 'The JSON body is too large.');

        try {
            $body = json_decode($content, false, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            abort(400, 'Malformed JSON body.');
        }

        abort_unless($body instanceof stdClass, 400, 'The JSON body must be an object.');

        return self::validate((array) $body, $rules);
    }

    public static function query(Request $request, array $rules = []): array
    {
        return self::validate($request->query(), self::PAGE_RULES + $rules);
    }

    private static function validate(array $input, array $rules): array
    {
        $unknown = array_diff_key($input, $rules);
        if ($unknown !== []) {
            throw ValidationException::withMessages(
                array_fill_keys(array_keys($unknown), 'This field is not allowed.'),
            );
        }

        return Validator::make($input, $rules)->validate();
    }
}
