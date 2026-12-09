<?php

declare(strict_types=1);

namespace App\Support\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Base class for every API Form Request.
 *
 * Authorization is deny-by-default: each request must explicitly override
 * authorize() (e.g. return true for public endpoints, or check a policy).
 * Validation failures are rendered by ApiExceptionRenderer (HTTP 422).
 */
abstract class ApiFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return false;
    }
}
