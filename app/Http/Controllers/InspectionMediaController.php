<?php

namespace App\Http\Controllers;

use App\Models\Inspection;
use App\Models\InspectionMedia;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 📸 پیشاندانی وێنە/ڤیدیۆی پشکنین.
 * فایلەکان گشتی نین: ستاف بە دەسەڵات دەیانبینێت، کڕیار تەنها لە ڕێگەی لینکی تایبەتی ڕاپۆرتەکەیەوە.
 */
class InspectionMediaController extends Controller
{
    /** ستاف: /inspections/media/{media} */
    public function staff(InspectionMedia $media): StreamedResponse
    {
        abort_unless(auth()->user()?->can('inspections.view'), 403);

        return $this->stream($media);
    }

    /** کڕیار: /r/{token}/media/{media} ← تەنها ئەگەر وێنەکە سەر بەو ڕاپۆرتە بێت */
    public function public(string $token, InspectionMedia $media): StreamedResponse
    {
        $inspection = Inspection::where('public_token', $token)->where('status', 'sent')->firstOrFail();
        abort_unless($media->inspectionItem?->inspection_id === $inspection->id, 404);

        return $this->stream($media);
    }

    private function stream(InspectionMedia $media): StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($media->file_path), 404);

        return $disk->response($media->file_path, null, ['Cache-Control' => 'private, max-age=86400']);
    }
}
