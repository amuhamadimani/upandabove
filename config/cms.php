<?php

return [
    // The programs that compress uploaded videos. Give full paths if they aren't on the PATH.
    'ffmpeg' => env('FFMPEG_PATH', 'ffmpeg'),
    'ffprobe' => env('FFPROBE_PATH', 'ffprobe'),
];
