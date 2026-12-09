"""Integration checks for the workstation encoder using generated media."""

import json
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest


class EncoderTest(unittest.TestCase):
    def encode(self, directory, width, height, with_captions=False):
        root = Path(directory)
        source = root / 'sample.mp4'
        caption_args = []
        if with_captions:
            captions = root / 'fixture.srt'
            captions.write_text('1\n00:00:00,000 --> 00:00:01,700\nSynthetic caption\n')
            caption_args = ['-i', str(captions), '-c:s', 'mov_text', '-metadata:s:s:0', 'language=eng']
        subprocess.run([
            'ffmpeg', '-nostdin', '-v', 'error', '-f', 'lavfi', '-i', f'color=size={width}x{height}:rate=12',
            *caption_args, '-t', '2', '-threads', '2', '-c:v', 'libx264', '-preset', 'ultrafast', str(source),
        ], check=True)
        output = root / 'output'
        result = subprocess.run([
            sys.executable, str(Path(__file__).with_name('encode.py')), str(source), str(output),
            '--mime', 'video/mp4', '--preset', 'ultrafast',
        ], check=True, text=True, capture_output=True)
        return output, json.loads(result.stdout)

    def test_low_resolution_is_not_upscaled(self):
        with tempfile.TemporaryDirectory() as directory:
            _, metadata = self.encode(directory, 480, 270)
            self.assertEqual([(480, 270)], [(item['width'], item['height']) for item in metadata['renditions']])

    def test_hd_ladder_poster_and_captions(self):
        with tempfile.TemporaryDirectory() as directory:
            output, metadata = self.encode(directory, 1920, 1080, with_captions=True)
            self.assertEqual([360, 480, 720, 1080], [item['height'] for item in metadata['renditions']])
            master = (output / 'master.m3u8').read_text()
            for height in [360, 480, 720, 1080]:
                self.assertIn(f'v{height}/index.m3u8', master)
                self.assertTrue((output / f'v{height}' / '00000.ts').is_file())
            self.assertEqual(2, metadata['duration_seconds'])
            self.assertEqual(2000, metadata['duration_ms'])
            self.assertEqual('eng', metadata['captions'])
            self.assertIn('Synthetic caption', (output / 'captions.vtt').read_text())
            self.assertGreater((output / 'poster.jpg').stat().st_size, 0)


if __name__ == '__main__':
    unittest.main()
