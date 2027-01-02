# Media Processing Profiles & FFmpeg Integration

Verified container versions: `ffmpeg version 9.1` and `ffprobe version 9.1` (Alpine 3.23 package).

## Security Controls

- All subprocesses invoke `exec.CommandContext` directly (zero shell invocation).
- Input protocols restricted to `-protocol_whitelist file,pipe`.
- Process groups terminated cleanly (`syscall.Kill(-pid, SIGKILL)`) on timeout or cancellation.
- Bounded stdout (`4 MiB` ffprobe), stderr (`64 KiB`), input (`2 GiB`), and output (`1 GiB`).
- Runs as non-root user `65532:65532` with isolated temp directory `/tmp/cineku-media` cleaned via `defer os.RemoveAll`.

## Profiles

1. **Metadata Extraction (`ffprobe_v1`)**: Container, duration, bitrate, codecs, dimensions, pixel format, exact rational frame rate (`frame_rate_num`/`frame_rate_den`, e.g. `24000/1001`), sample rate, channels, rotation, color info, timecode, VFR detection. Arbitrary embedded tags (e.g. GPS) are stripped.
2. **Thumbnails (`thumb_640x360_jpg`)**: Max 640×360, aspect ratio preserved, no upscaling, `-map_metadata -1`, JPEG. Video thumbnail seeks deterministically with frame-0 fallback.
3. **Browser Proxy (`proxy_720p_h264`)**: MP4, `libx264` (`veryfast`, CRF 26, `yuv420p`), AAC 96k stereo (when audio present), max 1280×720, no upscaling, `-movflags +faststart`. Not an editorial master.
4. **Audio Waveform (`waveform_120_v1`)**: Streams mono 8 kHz s16le PCM via `pipe:1` into bounded peak buckets (schema v1) without buffering full audio in memory.
