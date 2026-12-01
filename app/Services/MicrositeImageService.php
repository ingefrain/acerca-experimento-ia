<?php
namespace App\Services;
use App\Models\Microsite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class MicrositeImageService
{
    public function update(Microsite $microsite, array $data, Request $request): void
    {
        $newPaths = [];
        try {
            $microsite->getConnection()->transaction(function () use ($microsite, $data, $request, &$newPaths) {
                $organization = \App\Models\Organization::whereKey($microsite->organization_id)->lockForUpdate()->firstOrFail();
                abort_unless((int) ($data['organization_id'] ?? $organization->id) === $organization->id, 403);
                if ($microsite->exists) {
                    $locked = Microsite::withoutGlobalScopes()->lockForUpdate()->findOrFail($microsite->id);
                    $microsite->setRawAttributes($locked->getAttributes(), true);
                }
                app(ProductSheetCapacity::class)->validateWrite($organization, $microsite, $data);
                $oldPhotos = $microsite->photos ?? [];
                $removed = array_intersect_key($oldPhotos, array_flip($request->input('remove_photos', [])));
                $photos = array_values(array_diff_key($oldPhotos, array_flip($request->input('remove_photos', []))));
                $uploads = $request->file('photos', []);
                if (count($uploads) > 1) {
                    throw ValidationException::withMessages(['photos' => 'Selecciona una sola fotografía por ficha.']);
                }
                if ($uploads) {
                    $removed = $oldPhotos;
                    $photos = [];
                } elseif (count($photos) > 1) {
                    throw ValidationException::withMessages(['photos' => 'Conserva una sola fotografía por ficha.']);
                }
                unset($data['photos'], $data['remove_photos']);
                if (! $microsite->exists) $microsite->save();
                foreach ($request->file('photos', []) as $index => $file) {
                    $path = app(ImageProcessor::class)->store($file, "microsites/{$microsite->id}/photos", 'photos.'.$index)['path'];
                    $photos[] = $path; $newPaths[] = $path;
                }
                app(ImageUploadService::class)->update($microsite, $data, $request, fn () => [
                    'logo' => ['logo_path', "microsites/{$microsite->id}/logo"],
                    'cover' => ['cover_path', "microsites/{$microsite->id}/cover"],
                ]);
                $microsite->forceFill(['photos' => $photos])->save();
                $microsite->getConnection()->afterCommit(function () use ($microsite, $removed) {
                    foreach ($removed as $path) {
                        try {
                            if (app(ImageProcessor::class)->isManaged($path, "microsites/{$microsite->id}/photos")
                                && ! Microsite::withoutGlobalScopes()->whereJsonContains('photos', $path)
                                    ->orWhere('logo_path', $path)->orWhere('cover_path', $path)->exists()
                                && ! \App\Models\MenuItem::withoutGlobalScopes()->where('image_path', $path)->exists()) {
                                Storage::disk('public')->delete($path);
                            }
                        } catch (\Throwable) {
                            \Illuminate\Support\Facades\Log::warning('microsite.photos_cleanup_failed');
                        }
                    }
                });
            });
        } catch (\Throwable $error) {
            foreach ($newPaths as $path) {
                try { Storage::disk('public')->delete($path); }
                catch (\Throwable) { \Illuminate\Support\Facades\Log::warning('microsite.photos_cleanup_failed'); }
            }
            throw $error;
        }
    }
}
