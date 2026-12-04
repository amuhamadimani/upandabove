<?php

namespace App\Http\Controllers;

use App\Http\Requests\CmsCallRequest;
use App\Http\Requests\VideoUploadRequest;
use App\Models\Media;
use App\Services\CmsActions;
use App\Services\CmsException;
use App\Services\MediaService;
use App\Site\Video;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/** The CMS page and the calls its screens make. Every route to here needs a signed-in user. */
class CmsController extends Controller
{
    private const FILES = [
        'app.js' => 'text/javascript; charset=utf-8',
        'icons.js' => 'text/javascript; charset=utf-8',
        'cms.css' => 'text/css; charset=utf-8',
        'Satoshi-Variable.woff2' => 'font/woff2',
        'parvis-logo.svg' => 'image/svg+xml',
    ];

    public function shell(): View
    {
        return view('admin.shell');
    }

    /** The screens' script, styles, font and logo. They are kept out of public/, so signing in comes first. */
    public function asset(string $file): BinaryFileResponse
    {
        abort_unless(isset(self::FILES[$file]), 404);

        return response()->file(resource_path("cms/dist/$file"), ['Content-Type' => self::FILES[$file], 'Cache-Control' => 'private, no-cache']);
    }

    public function call(CmsCallRequest $request, CmsActions $actions, string $action): JsonResponse
    {
        if (! $actions->knows($action)) {
            return response()->json(['error' => 'Unknown action.'], 400);
        }

        return $this->answer(fn () => $actions->call($action, $request->validated('args'), $request->user()->username));
    }

    /** A video arrives as a file, not as text, and is compressed before this answers. */
    public function video(VideoUploadRequest $request, MediaService $media): JsonResponse
    {
        set_time_limit(400);
        $file = $request->file('video');

        return $this->answer(fn () => $media->uploadVideo($file->getRealPath(), $file->getClientOriginalName()));
    }

    /** The answer the screens expect: {"value": ...} or a sentence they can show. */
    private function answer(Closure $work): JsonResponse
    {
        try {
            return response()->json(['value' => $work()]);
        } catch (CmsException $e) {
            return response()->json(['error' => $e->getMessage()], 400);
        } catch (LockTimeoutException) {
            return response()->json(['error' => 'The CMS is busy with another change. Try again in a moment.'], 400);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Something went wrong. Nothing was changed; try again.'], 500);
        }
    }

    /** An upload as the screens show it. For a video, ?still=1 gives the frame shown before it plays. */
    public function image(Request $request, MediaService $media, string $id): Response|BinaryFileResponse
    {
        $picture = Media::find($id);
        abort_unless($picture && $media->isStored($picture), 404);
        $name = $media->fileName($picture);
        $type = $picture->mime;
        if (Video::is($name)) {
            if ($request->boolean('still')) {
                [$name, $type] = [Video::still($name), 'image/webp'];
            } else {
                // Sent as a file so the browser can ask for parts of it.
                return response()->file(Storage::disk('media')->path($name), ['Content-Type' => $type])->setPrivate()->setMaxAge(3600);
            }
        }

        return response(Storage::disk('media')->get($name), 200, [
            'Content-Type' => $type,
            // An uploaded SVG could carry a script; the sandbox keeps it inert if someone opens it directly.
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
