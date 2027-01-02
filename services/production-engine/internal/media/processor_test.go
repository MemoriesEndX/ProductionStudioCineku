package media

import (
	"context"
	"errors"
	"math"
	"os"
	"os/exec"
	"path/filepath"
	"testing"
	"time"
)

func requireFFmpeg(t *testing.T) *Processor {
	t.Helper()
	if _, err := exec.LookPath("ffmpeg"); err != nil {
		t.Skip("ffmpeg not installed in this test environment")
	}
	if _, err := exec.LookPath("ffprobe"); err != nil {
		t.Skip("ffprobe not installed in this test environment")
	}
	return NewProcessor(64*1024, 4*1024*1024, 256*1024*1024)
}

func TestReferenceFixturesFFmpegAndFFprobe(t *testing.T) {
	proc := requireFFmpeg(t)
	ctx, cancel := context.WithTimeout(context.Background(), 60*time.Second)
	defer cancel()

	ffv, fpv, err := proc.CheckBinaries(ctx)
	if err != nil {
		t.Fatal(err)
	}
	t.Logf("ffmpeg=%s | ffprobe=%s", ffv, fpv)

	tmp := t.TempDir()

	// 1. Reference 10s, 1920x1080, 24fps video
	ref1080 := filepath.Join(tmp, "ref_1080p_24fps.mp4")
	if out, err := exec.CommandContext(ctx, "ffmpeg", "-y", "-v", "error",
		"-f", "lavfi", "-i", "color=c=blue:s=1920x1080:r=24:d=10",
		"-c:v", "libx264", "-preset", "ultrafast", "-pix_fmt", "yuv420p", ref1080,
	).CombinedOutput(); err != nil {
		t.Fatalf("gen 1080p failed: %v %s", err, out)
	}
	m1, err := proc.ExtractMetadata(ctx, ref1080)
	if err != nil {
		t.Fatalf("extract 1080p failed: %v", err)
	}
	if m1.Width == nil || *m1.Width != 1920 || m1.Height == nil || *m1.Height != 1080 {
		t.Fatalf("unexpected dimensions: %v x %v", m1.Width, m1.Height)
	}
	if m1.FrameRateNum == nil || m1.FrameRateDen == nil || *m1.FrameRateNum != 24 || *m1.FrameRateDen != 1 {
		t.Fatalf("expected 24/1 fps, got %v/%v", m1.FrameRateNum, m1.FrameRateDen)
	}
	if m1.DurationMs == nil || math.Abs(float64(*m1.DurationMs-10000)) > 250 {
		t.Fatalf("expected ~10000ms duration, got %v", m1.DurationMs)
	}

	// 2. Rational 24000/1001 frame-rate video
	refNtsc := filepath.Join(tmp, "ref_24000_1001.mp4")
	if out, err := exec.CommandContext(ctx, "ffmpeg", "-y", "-v", "error",
		"-f", "lavfi", "-i", "testsrc=size=1280x720:rate=24000/1001:duration=2",
		"-f", "lavfi", "-i", "sine=frequency=440:duration=2",
		"-c:v", "libx264", "-preset", "ultrafast", "-pix_fmt", "yuv420p",
		"-c:a", "aac", "-shortest", refNtsc,
	).CombinedOutput(); err != nil {
		t.Fatalf("gen ntsc failed: %v %s", err, out)
	}
	m2, err := proc.ExtractMetadata(ctx, refNtsc)
	if err != nil {
		t.Fatalf("extract ntsc failed: %v", err)
	}
	if m2.FrameRateNum == nil || m2.FrameRateDen == nil || *m2.FrameRateNum != 24000 || *m2.FrameRateDen != 1001 {
		t.Fatalf("expected exact 24000/1001 rational fps, got %v/%v", m2.FrameRateNum, m2.FrameRateDen)
	}
	if !m2.HasAudio || !m2.HasVideo {
		t.Fatalf("expected both video and audio streams")
	}

	// 3. Video thumbnail (<= 640x360)
	vThumb := filepath.Join(tmp, "vthumb.jpg")
	tw, th, err := proc.GenerateVideoThumbnail(ctx, refNtsc, vThumb, m2.DurationMs)
	if err != nil {
		t.Fatalf("video thumbnail failed: %v", err)
	}
	if tw <= 0 || tw > 640 || th <= 0 || th > 360 {
		t.Fatalf("thumbnail dimensions out of bounds: %dx%d", tw, th)
	}

	// 4. Browser-compatible video proxy (MP4 H.264/AAC)
	proxyPath := filepath.Join(tmp, "proxy.mp4")
	pw, ph, err := proc.GenerateVideoProxy(ctx, refNtsc, proxyPath, m2.HasAudio)
	if err != nil {
		t.Fatalf("proxy generation failed: %v", err)
	}
	if pw <= 0 || pw > 1280 || ph <= 0 || ph > 720 {
		t.Fatalf("proxy dimensions out of bounds: %dx%d", pw, ph)
	}
	pm, err := proc.ExtractMetadata(ctx, proxyPath)
	if err != nil {
		t.Fatalf("probe proxy failed: %v", err)
	}
	if pm.VideoCodec == nil || *pm.VideoCodec != "h264" || pm.PixelFormat == nil || *pm.PixelFormat != "yuv420p" {
		t.Fatalf("proxy not browser-compatible: codec=%v pix_fmt=%v", pm.VideoCodec, pm.PixelFormat)
	}

	// 5. Audio waveform extraction from video
	wfPath := filepath.Join(tmp, "waveform.json")
	wf, err := proc.GenerateWaveform(ctx, refNtsc, wfPath, *m2.DurationMs, 64)
	if err != nil {
		t.Fatalf("waveform failed: %v", err)
	}
	if wf.SchemaVersion != 1 || wf.BucketCount != 64 || len(wf.Peaks) != 64 {
		t.Fatalf("invalid waveform output: %+v", wf)
	}

	// 6. Corrupt media rejection
	corrupt := filepath.Join(tmp, "corrupt.mp4")
	_ = os.WriteFile(corrupt, []byte("not a real video file"), 0o600)
	if _, err := proc.ExtractMetadata(ctx, corrupt); !errors.Is(err, ErrCorruptMedia) {
		t.Fatalf("expected ErrCorruptMedia, got %v", err)
	}
}
