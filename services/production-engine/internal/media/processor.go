package media

import (
	"bytes"
	"context"
	"encoding/binary"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"math"
	"os"
	"os/exec"
	"strconv"
	"strings"
	"syscall"
	"time"

	"github.com/MemoriesEndX/ProductionStudioCineku/services/production-engine/internal/jobs"
)

var (
	ErrUnsupportedMedia = errors.New("unsupported media format")
	ErrCorruptMedia     = errors.New("corrupt or unreadable media")
	ErrOutputTooLarge   = errors.New("media output exceeded allowed size")
	ErrTimeout          = errors.New("media processing timed out")
)

type Processor struct {
	MaxStderrBytes  int
	MaxFFprobeBytes int
	MaxOutputBytes  int64
}

func NewProcessor(maxStderrBytes, maxFFprobeBytes int, maxOutputBytes int64) *Processor {
	if maxStderrBytes <= 0 {
		maxStderrBytes = 64 * 1024
	}
	if maxFFprobeBytes <= 0 {
		maxFFprobeBytes = 4 * 1024 * 1024
	}
	if maxOutputBytes <= 0 {
		maxOutputBytes = 1024 * 1024 * 1024
	}
	return &Processor{
		MaxStderrBytes:  maxStderrBytes,
		MaxFFprobeBytes: maxFFprobeBytes,
		MaxOutputBytes:  maxOutputBytes,
	}
}

type limitedBuffer struct {
	buf bytes.Buffer
	max int
}

func (l *limitedBuffer) Write(p []byte) (int, error) {
	remaining := l.max - l.buf.Len()
	if remaining <= 0 {
		return len(p), nil
	}
	if len(p) > remaining {
		_, _ = l.buf.Write(p[:remaining])
		return len(p), nil
	}
	return l.buf.Write(p)
}

func (l *limitedBuffer) Bytes() []byte  { return l.buf.Bytes() }
func (l *limitedBuffer) String() string { return l.buf.String() }

func (p *Processor) CheckBinaries(ctx context.Context) (ffmpegVersion, ffprobeVersion string, err error) {
	ctx, cancel := context.WithTimeout(ctx, 5*time.Second)
	defer cancel()
	out, err := exec.CommandContext(ctx, "ffmpeg", "-version").Output()
	if err != nil {
		return "", "", fmt.Errorf("ffmpeg unavailable: %w", err)
	}
	ffmpegVersion = firstLine(string(out))

	out2, err := exec.CommandContext(ctx, "ffprobe", "-version").Output()
	if err != nil {
		return ffmpegVersion, "", fmt.Errorf("ffprobe unavailable: %w", err)
	}
	ffprobeVersion = firstLine(string(out2))
	return ffmpegVersion, ffprobeVersion, nil
}

func firstLine(s string) string {
	s = strings.TrimSpace(s)
	if idx := strings.IndexByte(s, '\n'); idx >= 0 {
		return s[:idx]
	}
	return s
}

func runSafeCommand(ctx context.Context, name string, args []string, maxStdout, maxStderr int) ([]byte, string, error) {
	cmd := exec.CommandContext(ctx, name, args...)
	cmd.SysProcAttr = &syscall.SysProcAttr{Setpgid: true}
	cmd.Cancel = func() error {
		if cmd.Process != nil {
			return syscall.Kill(-cmd.Process.Pid, syscall.SIGKILL)
		}
		return nil
	}
	stdout := &limitedBuffer{max: maxStdout}
	stderr := &limitedBuffer{max: maxStderr}
	cmd.Stdout = stdout
	cmd.Stderr = stderr
	err := cmd.Run()
	if errors.Is(ctx.Err(), context.DeadlineExceeded) {
		return stdout.Bytes(), stderr.String(), ErrTimeout
	}
	return stdout.Bytes(), stderr.String(), err
}

type ffprobeOutput struct {
	Format struct {
		FormatName string            `json:"format_name"`
		Duration   string            `json:"duration"`
		Size       string            `json:"size"`
		BitRate    string            `json:"bit_rate"`
		Tags       map[string]string `json:"tags"`
	} `json:"format"`
	Streams []struct {
		Index          int               `json:"index"`
		CodecType      string            `json:"codec_type"`
		CodecName      string            `json:"codec_name"`
		Width          int               `json:"width"`
		Height         int               `json:"height"`
		PixFmt         string            `json:"pix_fmt"`
		RFrameRate     string            `json:"r_frame_rate"`
		AvgFrameRate   string            `json:"avg_frame_rate"`
		SampleRate     string            `json:"sample_rate"`
		Channels       int               `json:"channels"`
		ColorSpace     string            `json:"color_space"`
		ColorTransfer  string            `json:"color_transfer"`
		ColorPrimaries string            `json:"color_primaries"`
		TimeBase       string            `json:"time_base"`
		Tags           map[string]string `json:"tags"`
		SideDataList   []struct {
			Rotation int `json:"rotation"`
		} `json:"side_data_list"`
	} `json:"streams"`
}

func (p *Processor) ExtractMetadata(ctx context.Context, inputPath string) (jobs.MetadataResult, error) {
	var res jobs.MetadataResult
	args := []string{
		"-v", "error",
		"-protocol_whitelist", "file,pipe",
		"-print_format", "json",
		"-show_format",
		"-show_streams",
		inputPath,
	}
	out, stderr, err := runSafeCommand(ctx, "ffprobe", args, p.MaxFFprobeBytes, p.MaxStderrBytes)
	if err != nil {
		if errors.Is(err, ErrTimeout) {
			return res, err
		}
		return res, fmt.Errorf("%w: %s", ErrCorruptMedia, firstLine(stderr))
	}

	var parsed ffprobeOutput
	if err := json.Unmarshal(out, &parsed); err != nil {
		return res, fmt.Errorf("%w: invalid ffprobe json", ErrCorruptMedia)
	}

	if parsed.Format.FormatName != "" {
		cf := parsed.Format.FormatName
		res.ContainerFormat = &cf
	}
	if d, err := strconv.ParseFloat(parsed.Format.Duration, 64); err == nil && d >= 0 && !math.IsNaN(d) && !math.IsInf(d, 0) {
		ms := int(math.Round(d * 1000))
		res.DurationMs = &ms
	}
	if sz, err := strconv.ParseInt(parsed.Format.Size, 10, 64); err == nil && sz >= 0 {
		res.ByteSize = &sz
	}
	if br, err := strconv.ParseInt(parsed.Format.BitRate, 10, 64); err == nil && br >= 0 {
		res.OverallBitrate = &br
	}
	if tc, ok := parsed.Format.Tags["timecode"]; ok && tc != "" {
		res.Timecode = &tc
	}

	res.StreamCount = len(parsed.Streams)
	res.SanitizedStreams = make([]map[string]any, 0, len(parsed.Streams))
	for _, st := range parsed.Streams {
		// Sanitize: never copy arbitrary tags like GPS location or user notes.
		res.SanitizedStreams = append(res.SanitizedStreams, map[string]any{
			"index":          st.Index,
			"codec_type":     st.CodecType,
			"codec_name":     st.CodecName,
			"width":          st.Width,
			"height":         st.Height,
			"r_frame_rate":   st.RFrameRate,
			"avg_frame_rate": st.AvgFrameRate,
			"sample_rate":    st.SampleRate,
			"channels":       st.Channels,
		})

		switch st.CodecType {
		case "video":
			if !res.HasVideo {
				res.HasVideo = true
				if st.CodecName != "" {
					v := st.CodecName
					res.VideoCodec = &v
				}
				if st.Width > 0 {
					w := st.Width
					res.Width = &w
				}
				if st.Height > 0 {
					h := st.Height
					res.Height = &h
				}
				if st.PixFmt != "" {
					pf := st.PixFmt
					res.PixelFormat = &pf
				}
				if num, den, ok := parseRational(st.RFrameRate); ok {
					res.FrameRateNum = &num
					res.FrameRateDen = &den
				}
				if st.AvgFrameRate != "" && st.AvgFrameRate != "0/0" {
					af := st.AvgFrameRate
					res.AvgFrameRate = &af
				}
				if st.RFrameRate != "" && st.AvgFrameRate != "" && st.AvgFrameRate != "0/0" && st.RFrameRate != st.AvgFrameRate {
					res.IsVFR = true
				}
				if st.ColorSpace != "" {
					cs := st.ColorSpace
					res.ColorSpace = &cs
				}
				if st.ColorTransfer != "" {
					ct := st.ColorTransfer
					res.ColorTransfer = &ct
				}
				if st.ColorPrimaries != "" {
					cp := st.ColorPrimaries
					res.ColorPrimaries = &cp
				}
				if st.TimeBase != "" {
					tb := st.TimeBase
					res.TimeBase = &tb
				}
				if rotStr, ok := st.Tags["rotate"]; ok {
					if r, err := strconv.Atoi(rotStr); err == nil {
						res.Rotation = &r
					}
				} else if len(st.SideDataList) > 0 && st.SideDataList[0].Rotation != 0 {
					r := st.SideDataList[0].Rotation
					res.Rotation = &r
				}
				if res.Timecode == nil {
					if tc, ok := st.Tags["timecode"]; ok && tc != "" {
						res.Timecode = &tc
					}
				}
			}
		case "audio":
			if !res.HasAudio {
				res.HasAudio = true
				if st.CodecName != "" {
					ac := st.CodecName
					res.AudioCodec = &ac
				}
				if sr, err := strconv.Atoi(st.SampleRate); err == nil && sr > 0 {
					res.SampleRate = &sr
				}
				if st.Channels > 0 {
					ch := st.Channels
					res.ChannelCount = &ch
				}
			}
		}
	}
	return res, nil
}

func (p *Processor) GenerateImageThumbnail(ctx context.Context, inputPath, outputPath string) (int, int, error) {
	args := []string{
		"-y", "-v", "error",
		"-protocol_whitelist", "file,pipe",
		"-i", inputPath,
		"-vf", "scale='min(640,iw)':'min(360,ih)':force_original_aspect_ratio=decrease",
		"-frames:v", "1",
		"-map_metadata", "-1",
		"-q:v", "4",
		outputPath,
	}
	_, stderr, err := runSafeCommand(ctx, "ffmpeg", args, 4096, p.MaxStderrBytes)
	if err != nil {
		if errors.Is(err, ErrTimeout) {
			return 0, 0, err
		}
		return 0, 0, fmt.Errorf("%w: %s", ErrCorruptMedia, firstLine(stderr))
	}
	return p.probeDimensions(ctx, outputPath)
}

func (p *Processor) GenerateVideoThumbnail(ctx context.Context, inputPath, outputPath string, durationMs *int) (int, int, error) {
	seekSec := 0.0
	if durationMs != nil && *durationMs > 2000 {
		seekSec = math.Min(1.0, float64(*durationMs)/4000.0)
	}
	args := []string{
		"-y", "-v", "error",
		"-protocol_whitelist", "file,pipe",
		"-ss", fmt.Sprintf("%.3f", seekSec),
		"-i", inputPath,
		"-vf", "scale='min(640,iw)':'min(360,ih)':force_original_aspect_ratio=decrease",
		"-frames:v", "1",
		"-map_metadata", "-1",
		"-q:v", "4",
		outputPath,
	}
	_, stderr, err := runSafeCommand(ctx, "ffmpeg", args, 4096, p.MaxStderrBytes)
	if err != nil && seekSec > 0 {
		// Fallback to frame 0 for very short/unseekable clips.
		args = []string{
			"-y", "-v", "error",
			"-protocol_whitelist", "file,pipe",
			"-i", inputPath,
			"-vf", "scale='min(640,iw)':'min(360,ih)':force_original_aspect_ratio=decrease",
			"-frames:v", "1",
			"-map_metadata", "-1",
			"-q:v", "4",
			outputPath,
		}
		_, stderr, err = runSafeCommand(ctx, "ffmpeg", args, 4096, p.MaxStderrBytes)
	}
	if err != nil {
		if errors.Is(err, ErrTimeout) {
			return 0, 0, err
		}
		return 0, 0, fmt.Errorf("%w: %s", ErrCorruptMedia, firstLine(stderr))
	}
	return p.probeDimensions(ctx, outputPath)
}

func (p *Processor) GenerateVideoProxy(ctx context.Context, inputPath, outputPath string, hasAudio bool) (int, int, error) {
	args := []string{
		"-y", "-v", "error",
		"-protocol_whitelist", "file,pipe",
		"-i", inputPath,
		"-map", "0:v:0",
	}
	if hasAudio {
		args = append(args, "-map", "0:a:0?")
	}
	args = append(args,
		"-vf", "scale='min(1280,iw)':'min(720,ih)':force_original_aspect_ratio=decrease,scale=trunc(iw/2)*2:trunc(ih/2)*2",
		"-c:v", "libx264",
		"-preset", "veryfast",
		"-crf", "26",
		"-pix_fmt", "yuv420p",
		"-movflags", "+faststart",
		"-map_metadata", "-1",
	)
	if hasAudio {
		args = append(args, "-c:a", "aac", "-b:a", "96k", "-ac", "2")
	} else {
		args = append(args, "-an")
	}
	args = append(args, outputPath)

	_, stderr, err := runSafeCommand(ctx, "ffmpeg", args, 4096, p.MaxStderrBytes)
	if err != nil {
		if errors.Is(err, ErrTimeout) {
			return 0, 0, err
		}
		return 0, 0, fmt.Errorf("%w: %s", ErrCorruptMedia, firstLine(stderr))
	}
	fi, err := os.Stat(outputPath)
	if err != nil {
		return 0, 0, err
	}
	if fi.Size() > p.MaxOutputBytes {
		return 0, 0, ErrOutputTooLarge
	}
	return p.probeDimensions(ctx, outputPath)
}

type WaveformData struct {
	SchemaVersion int       `json:"schema_version"`
	BucketCount   int       `json:"bucket_count"`
	DurationMs    int       `json:"duration_ms"`
	Peaks         []float64 `json:"peaks"`
}

// GenerateWaveform streams decoded mono 8 kHz s16le PCM from FFmpeg directly into bounded peak buckets
// without buffering the entire decoded audio stream in memory.
func (p *Processor) GenerateWaveform(ctx context.Context, inputPath, outputPath string, durationMs int, bucketCount int) (WaveformData, error) {
	if bucketCount <= 0 || bucketCount > 1000 {
		bucketCount = 120
	}
	args := []string{
		"-v", "error",
		"-protocol_whitelist", "file,pipe",
		"-i", inputPath,
		"-vn",
		"-ac", "1",
		"-ar", "8000",
		"-f", "s16le",
		"pipe:1",
	}
	cmd := exec.CommandContext(ctx, "ffmpeg", args...)
	cmd.SysProcAttr = &syscall.SysProcAttr{Setpgid: true}
	stdout, err := cmd.StdoutPipe()
	if err != nil {
		return WaveformData{}, err
	}
	stderr := &limitedBuffer{max: p.MaxStderrBytes}
	cmd.Stderr = stderr
	if err := cmd.Start(); err != nil {
		return WaveformData{}, err
	}

	estSamples := int64(float64(durationMs) / 1000.0 * 8000.0)
	if estSamples < int64(bucketCount) {
		estSamples = int64(bucketCount)
	}
	samplesPerBucket := estSamples / int64(bucketCount)
	if samplesPerBucket < 1 {
		samplesPerBucket = 1
	}

	peaks := make([]float64, bucketCount)
	buf := make([]byte, 8192)
	var sampleIdx int64
	for {
		n, rerr := stdout.Read(buf)
		for i := 0; i+1 < n; i += 2 {
			val := int16(binary.LittleEndian.Uint16(buf[i : i+2]))
			amp := math.Abs(float64(val)) / 32768.0
			bIdx := int(sampleIdx / samplesPerBucket)
			if bIdx >= bucketCount {
				bIdx = bucketCount - 1
			}
			if amp > peaks[bIdx] {
				peaks[bIdx] = math.Round(amp*1000) / 1000
			}
			sampleIdx++
		}
		if rerr == io.EOF {
			break
		}
		if rerr != nil {
			_ = cmd.Wait()
			return WaveformData{}, rerr
		}
	}
	if err := cmd.Wait(); err != nil {
		return WaveformData{}, fmt.Errorf("%w: %s", ErrCorruptMedia, firstLine(stderr.String()))
	}

	actualDurationMs := durationMs
	if actualDurationMs <= 0 && sampleIdx > 0 {
		actualDurationMs = int(math.Round(float64(sampleIdx) / 8000.0 * 1000.0))
	}
	wf := WaveformData{
		SchemaVersion: 1,
		BucketCount:   bucketCount,
		DurationMs:    actualDurationMs,
		Peaks:         peaks,
	}
	raw, err := json.Marshal(wf)
	if err != nil {
		return wf, err
	}
	if err := os.WriteFile(outputPath, raw, 0o600); err != nil {
		return wf, err
	}
	return wf, nil
}

func (p *Processor) probeDimensions(ctx context.Context, path string) (int, int, error) {
	meta, err := p.ExtractMetadata(ctx, path)
	if err != nil {
		return 0, 0, err
	}
	var w, h int
	if meta.Width != nil {
		w = *meta.Width
	}
	if meta.Height != nil {
		h = *meta.Height
	}
	return w, h, nil
}

func parseRational(s string) (int, int, bool) {
	parts := strings.Split(s, "/")
	if len(parts) != 2 {
		return 0, 0, false
	}
	num, err1 := strconv.Atoi(parts[0])
	den, err2 := strconv.Atoi(parts[1])
	if err1 != nil || err2 != nil || num <= 0 || den <= 0 {
		return 0, 0, false
	}
	return num, den, true
}
