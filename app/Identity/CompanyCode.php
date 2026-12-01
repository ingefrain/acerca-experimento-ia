<?php
namespace App\Identity;
use Illuminate\Validation\ValidationException;
/** Shared formatting contract; local onboarding deliberately keeps its 8-character limit. */
final class CompanyCode {
 public static function normalized(mixed $value,string $field='company_code',int $maximum=12):string {
  if(!is_string($value))throw ValidationException::withMessages([$field=>'Escribe el código de empresa.']);
  $code=strtoupper(trim($value));
  if(strlen($code)<3||strlen($code)>$maximum)throw ValidationException::withMessages([$field=>"El código debe tener entre 3 y $maximum caracteres."]);
  if(!preg_match('/\A[A-Z]/',$code))throw ValidationException::withMessages([$field=>'El código debe comenzar con una letra de A a Z.']);
  if(!preg_match('/\A[A-Z][A-Z0-9]*\z/',$code))throw ValidationException::withMessages([$field=>'Usa sólo letras de A a Z y números; sin espacios, acentos ni símbolos.']);
  return $code;
 }
}
