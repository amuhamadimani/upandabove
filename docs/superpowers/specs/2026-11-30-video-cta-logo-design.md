# Video uploads, client website link, replace logo file

Client feedback of November 2026. Approved by the user on 2026-11-30 (no sound, 50 MB, ffmpeg).

## Video (cover and gallery)
- Upload MP4, MOV or WebM, up to 50 MB and 30 seconds. One request, `POST /admin/api/uploadVideo`
  (multipart): the screen shows the upload percentage, then "Making it web-ready…".
- The server runs ffmpeg during that request: MP4 (H.264, no sound, at most 1920 px either way,
  30 fps at most, faststart) and one frame as a WebP still. Only those two files are kept.
- ffmpeg is told the container (from the file's bytes) and may read only local files, so a playlist
  or other trick file can't make it read anything else.
- One `media` row (kind `work`, mime `video/mp4`, `duration`); the still is `{id}.webp` beside
  `{id}.mp4`. Publishing copies both. The website knows a video by `.mp4`.
- Website: muted, looping, plays when on screen; the still alone when motion is turned off.
- Rejected: compressing in the browser (works on any host, less control); a queue with cron
  (more moving parts). Risk kept: the host must allow ffmpeg; check before launch.

## Client website link
`works.link_url`, `works.link_label` (default "Visit website"). http(s) only; shown under the
work's details, opens in a new tab.

## Replace logo file
Action `replaceClientLogo(id, upload)`: same name and position, the old file is removed.
