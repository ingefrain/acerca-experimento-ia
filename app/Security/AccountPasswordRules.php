<?php
namespace App\Security;
use Illuminate\Validation\Rules\Password;
final class AccountPasswordRules
{
    public const MIN = 8;
    public const MAX = 72;
    public static function rules(): array
    {
        return ['required', 'string', 'max:'.self::MAX, 'confirmed', Password::min(self::MIN)->mixedCase()->numbers()];
    }
}
