#!/usr/bin/env python3
"""Encode one local source to a self-contained adaptive HLS directory."""

import argparse
import json
import math
from pathlib import Path
import subprocess
from fractions import Fraction

LADDER = (
    (360, 640, 700, '3.0', '1e'),
    (480, 854, 1200, '3.1', '1f'),
    (720, 1280, 2400, '3.1', '1f'),
    (1080, 1920, 4500, '4.0', '28'),
)
CONTAINERS = {'video/mp4': 'mov', 'video/quicktime': 'mov', 'video/webm': 'matroska'}


def run(args):
    # Do not let container side references open remote protocols.
    return subprocess.run(args, check=True, capture_output=True, text=True)


def encode(source, output, mime, preset, threads):
    input_args = ['-protocol_whitelist', 'file', '-f', CONTAINERS[mime]]
    if CONTAINERS[mime] == 'mov':
        input_args += ['-enable_drefs', '0']
    info = json.loads(run(['ffprobe', '-v', 'error', *input_args, '-show_streams',
                           '-show_format', '-of', 'json', str(source)]).stdout)
    streams = info['streams']
    picture = next((s for s in streams if s['codec_type'] == 'video'
                    and not s.get('disposition', {}).get('attached_pic')), None)
    if picture is None:
        raise ValueError('The source contains no playable video track.')
    duration = float(info['format']['duration'])
    if not math.isfinite(duration) or not 1 <= duration <= 21600:
        raise ValueError('Video duration must be between one second and six hours.')
    width, height = picture['width'], picture['height']
    if min(width, height) < 2 or max(width, height) > 8192 or width * height > 35_389_440:
        raise ValueError('The source dimensions are unsupported.')
    aspect = picture.get('sample_aspect_ratio', '1:1')
    sar = Fraction(aspect.replace(':', '/')) if aspect not in {'N/A', '0:1'} else 1
    # Use square pixels and preserve display aspect without increasing either dimension.
    if sar >= 1:
        height /= sar
    else:
        width *= sar
    if any(abs(item.get('rotation', 0)) % 180 == 90 for item in picture.get('side_data_list', [])):
        width, height = height, width

    eligible = [rung for rung in LADDER if rung[0] <= height] or [LADDER[0]]
    audio = any(s['codec_type'] == 'audio' for s in streams)
    # Cap frame rate while preserving whole-number slow source frame rates.
    fps = min(30, max(1, round(float(Fraction(picture['avg_frame_rate'] if picture['avg_frame_rate'] != '0/0' else '30')))))
    prefix = ['ffmpeg', '-nostdin', '-v', 'error', '-filter_threads', str(threads), '-threads',
              str(threads), *input_args, '-i', str(source)]
    output.mkdir(parents=True, exist_ok=False)
    variants = []
    master = ['#EXTM3U', '#EXT-X-VERSION:3', '#EXT-X-INDEPENDENT-SEGMENTS']
    for target_height, target_width, kbps, level, codec_level in eligible:
        scale = min(target_width / width, target_height / height, 1)
        w, h = (max(2, min(int(dimension) // 2, round(dimension * scale / 2)) * 2)
                for dimension in (width, height))
        if any(rung['width'] == w and rung['height'] == h for rung in variants):
            continue
        label = str(h)
        name = f'v{label}'
        directory = output / name
        directory.mkdir()
        run([*prefix, '-map', f"0:{picture['index']}", '-map', '0:a:0?', '-sn', '-dn',
             '-map_metadata', '-1', '-map_chapters', '-1', '-vf', f'scale={w}:{h},setsar=1,fps={fps}',
             '-c:v', 'libx264', '-threads', str(threads), '-profile:v', 'main', '-level:v', level,
             '-preset', preset, '-pix_fmt', 'yuv420p',
             '-crf', '22', '-maxrate', f'{kbps}k', '-bufsize', f'{2 * kbps}k',
             '-g', str(fps * 4), '-keyint_min', str(fps * 4), '-sc_threshold', '0',
             '-c:a', 'aac', '-b:a', '96k', '-ac', '2', '-ar', '48000', '-f', 'hls',
             '-hls_time', '4', '-hls_playlist_type', 'vod', '-hls_flags', 'independent_segments',
             '-hls_segment_filename', str(directory / '%05d.ts'), str(directory / 'index.m3u8')])
        durations = [float(line.split(':', 1)[1].rstrip(','))
                     for line in (directory / 'index.m3u8').read_text().splitlines()
                     if line.startswith('#EXTINF:')]
        sizes = [path.stat().st_size for path in sorted(directory.glob('*.ts'))]
        if not sizes or len(sizes) != len(durations) or min(durations) <= 0:
            raise ValueError('FFmpeg did not produce a complete set of video segments.')
        average = math.ceil(8 * sum(sizes) / sum(durations))
        peak = math.ceil(max(8 * size / seconds for size, seconds in zip(sizes, durations, strict=True)))
        codecs = f'avc1.4d40{codec_level}' + (',mp4a.40.2' if audio else '')
        master.extend([f'#EXT-X-STREAM-INF:BANDWIDTH={peak},AVERAGE-BANDWIDTH={average},'
                       f'RESOLUTION={w}x{h},FRAME-RATE={fps:.3f},CODECS="{codecs}"',
                       f'{name}/index.m3u8'])
        variants.append({'width': w, 'height': h, 'segments': len(sizes), 'bandwidth': peak})

    run([*prefix, '-ss', str(min(2, duration / 2)), '-map', f"0:{picture['index']}", '-frames:v', '1',
         '-vf', "scale='min(480,iw)':-2", '-threads', str(threads), '-update', '1', str(output / 'poster.jpg')])
    captions = next((s for s in streams if s['codec_type'] == 'subtitle'
                     and s['codec_name'] in {'mov_text', 'subrip', 'webvtt', 'ass', 'ssa'}), None)
    metadata = {'duration_seconds': math.ceil(duration), 'duration_ms': round(duration * 1000), 'renditions': variants}
    if captions:
        run([*prefix, '-map', f"0:{captions['index']}", '-c:s', 'webvtt', str(output / 'captions.vtt')])
        language = captions.get('tags', {}).get('language', 'und').lower()
        metadata['captions'] = language if language.isascii() and language.isalpha() and len(language) in (2, 3) else 'und'
    (output / 'master.m3u8').write_text('\n'.join(master) + '\n')
    metadata['output_bytes'] = sum(path.stat().st_size for path in output.rglob('*') if path.is_file())
    print(json.dumps(metadata))


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('source', type=Path)
    parser.add_argument('output', type=Path)
    parser.add_argument('--mime', choices=CONTAINERS, required=True)
    parser.add_argument('--preset', choices=['ultrafast', 'veryfast', 'fast', 'medium'], default='fast')
    parser.add_argument('--threads', type=int, choices=range(1, 17), default=2)
    settings = parser.parse_args()
    try:
        encode(settings.source.resolve(), settings.output.resolve(), settings.mime, settings.preset, settings.threads)
    except subprocess.CalledProcessError as failure:
        raise SystemExit(f'FFmpeg or FFprobe failed: {failure.stderr[-2000:]}') from None
    except (ValueError, KeyError, ZeroDivisionError) as failure:
        raise SystemExit(f'Invalid or unsupported video: {failure}') from None
