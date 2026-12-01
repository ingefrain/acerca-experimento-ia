<?php

namespace App\Http\Requests;

class SaveLoyaltyProgramRequest extends FoundationRequest
{
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        if ($this->input('primary_color') === null || $this->input('primary_color') === '') {
            $this->merge(['primary_color' => '#7A3CFF']);
        }
        $rows = $this->input('milestones', []);
        $this->merge(['milestones' => is_array($rows) ? array_values($rows) : $rows]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', 'regex:/\\S/u'],
            'primary_color' => ['sometimes', 'string', 'regex:/\A#[0-9a-fA-F]{6}\z/'],
            'visits_required' => ['required', 'integer', 'between:1,100'],
            'milestones' => ['present', 'array', 'max:100'],
            'milestones.*' => ['array:position,description'],
            'milestones.*.position' => ['required', 'integer', 'distinct', 'min:1', 'max:'.$this->integer('visits_required')],
            'milestones.*.description' => ['required', 'string', 'max:500', 'regex:/\\S/u'],
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'nombre del programa', 'primary_color' => 'color', 'visits_required' => 'cantidad de visitas',
            'milestones.*.position' => 'visita con recompensa', 'milestones.*.description' => 'descripción de recompensa'];
    }
}
