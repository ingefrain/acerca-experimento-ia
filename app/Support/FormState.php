<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

class FormState
{
    private array $fieldIds = [];

    private int $sequence = 0;

    public function __construct(public string $identity) {}

    public function active(): bool
    {
        $previous = old('_form');

        return ! $previous || $previous === $this->identity;
    }

    public function old(string $name, mixed $default = null): mixed
    {
        return $this->active() ? old($this->key($name), $default) : $default;
    }

    public function hasOld(string $name): bool
    {
        return $this->active() && session()->hasOldInput($this->key($name));
    }

    private function key(string $name): string
    {
        return trim(str_replace(['[', ']'], ['.', ''], $name), '.');
    }

    private function error(string $name): ?string
    {
        $errors = session('errors');

        return $this->active() && $errors ? $errors->first($this->key($name)) ?: $errors->first($this->key($name).'.*') : null;
    }

    private function id(string $name): string
    {
        return $this->fieldIds[$name] ?? 'field-'.substr(hash('sha256', $this->identity.'|'.$name), 0, 16);
    }

    public function attributes(string $name, bool $hasId = true, ?string $explicitId = null): HtmlString
    {
        if ($explicitId !== null) {
            $this->fieldIds[$name] = $explicitId;
        } elseif (! $hasId) {
            $this->fieldIds[$name] = 'field-'.substr(hash('sha256', $this->identity.'|'.$name), 0, 16).'-'.(++$this->sequence);
        }
        $id = e($this->id($name));

        return new HtmlString(($hasId ? '' : ' id="'.$id.'"').' aria-invalid="'.($this->error($name) ? 'true' : 'false').'"'.($this->error($name) ? ' aria-describedby="'.$id.'-error"' : ''));
    }

    public function feedback(string $name): HtmlString
    {
        $message = $this->error($name);

        return new HtmlString($message ? '<p class="field-error foundation-error" id="'.e($this->id($name)).'-error" role="alert">'.e($message).'</p>' : '');
    }
}
