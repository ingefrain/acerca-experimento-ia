<?php

namespace App\Services;

use App\Models\MenuItem;
use App\Models\Microsite;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ImageUploadService
{
    public function __construct(private ImageProcessor $processor) {}

    public function update(Model $model, array $data, Request $request, callable $fields): void
    {
        $newPaths = [];
        $oldPaths = [];
        $connection = $model->getConnection();
        try {
            $connection->transaction(function () use ($model, $data, $request, $fields, &$newPaths, &$oldPaths) {
                if ($model->exists) {
                    $locked = $model->newQueryWithoutScopes()->lockForUpdate()->findOrFail($model->getKey());
                    $model->setRawAttributes($locked->getAttributes(), true);
                } else {
                    if (! $model->save()) {
                        throw new \RuntimeException('No se pudo crear el recurso de imagen.');
                    }
                }
                foreach ($fields() as $field => [$column, $directory]) {
                    $old = $model->$column;
                    if ($request->hasFile($field)) {
                        $result = $this->processor->store($request->file($field), $directory, $field);
                        $data[$column] = $result['path'];
                        $newPaths[] = $result['path'];
                    } elseif ($request->boolean('remove_'.$field)) {
                        $data[$column] = null;
                    }
                    if (array_key_exists($column, $data) && $old !== $data[$column] && $this->processor->isManaged($old, $directory)) {
                        $oldPaths[] = $old;
                    }
                    unset($data[$field], $data['remove_'.$field]);
                }
                if (! $model->fill($data)->save()) {
                    throw new \RuntimeException('No se pudo guardar la referencia de imagen.');
                }
            });
        } catch (Throwable $exception) {
            foreach ($newPaths as $path) {
                $this->delete($path);
            }
            throw $exception;
        }
        // Never remove a still-referenced asset, including references from another module.
        $connection->afterCommit(function () use ($oldPaths) {
            foreach (array_unique($oldPaths) as $path) {
                try {
                    if (! Microsite::withoutGlobalScopes()->where('logo_path', $path)->orWhere('cover_path', $path)->orWhereJsonContains('photos', $path)->exists()
                        && ! MenuItem::withoutGlobalScopes()->where('image_path', $path)->exists()
                        && (! str_starts_with($path, 'loyalty/') || ! \App\Models\LoyaltyProgram::withoutGlobalScopes()->where('logo_path', $path)->exists())) {
                        $this->delete($path);
                    }
                } catch (Throwable $exception) {
                    Log::warning('No se pudo comprobar la referencia del asset anterior.', ['path' => $path]);
                }
            }
        });
    }

    private function delete(string $path): void
    {
        try {
            if (! Storage::disk('public')->delete($path)) {
                Log::warning('No se pudo eliminar un asset administrado.', ['path' => $path]);
            }
        } catch (Throwable $exception) {
            Log::warning('No se pudo eliminar un asset administrado.', ['path' => $path]);
        }
    }
}
