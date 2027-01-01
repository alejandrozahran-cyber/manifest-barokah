#!/usr/bin/env python3
"""Fail the Android build if notification sounds or required brand assets disappear."""
import argparse
import hashlib
import re
import subprocess
import wave
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
SOUNDS = {
    'notif_imut.wav': (22050, 0.5, 0.8),
    'sos_morse.wav': (16000, 3.5, 3.7),
}
FLUTTER_ASSETS = ('icon-512.png', 'logo-barokah.png', 'maskot-barokah.png')


def verify_zip(apk: Path) -> None:
    with zipfile.ZipFile(apk) as archive:
        for filename, (rate, shortest, longest) in SOUNDS.items():
            raw = ROOT / 'android/app/src/main/res/raw' / filename
            with wave.open(str(raw), 'rb') as sound:
                duration = sound.getnframes() / sound.getframerate()
                if sound.getframerate() != rate or sound.getnchannels() != 1 or sound.getsampwidth() != 2 or not shortest <= duration <= longest:
                    raise ValueError(f'Format/durasi suara salah: {filename}')
            expected = raw.read_bytes()
            # Android's optimizer can rename res/raw paths. Compare the actual
            # bytes, not just a guessed ZIP filename; candidate size filters
            # avoid inflating unrelated APK entries.
            digest = hashlib.sha256(expected).digest()
            candidates = [entry for entry in archive.infolist() if entry.filename.startswith('res/') and entry.file_size == len(expected)]
            if not any(hashlib.sha256(archive.read(entry)).digest() == digest for entry in candidates):
                raise ValueError(f'Suara tidak ada atau berubah di APK: {filename}')
            print(f'OK suara {filename}: {duration:.2f} detik, SHA-256 cocok')
        for filename in FLUTTER_ASSETS:
            expected = (ROOT / 'assets' / filename).read_bytes()
            actual = archive.read(f'assets/flutter_assets/assets/{filename}')
            if actual != expected:
                raise ValueError(f'Aset Flutter berubah: {filename}')
            print(f'OK aset Flutter: {filename}')


def verify_resources(resources: str) -> None:
    for identifier in ('raw/notif_imut', 'raw/sos_morse', 'mipmap/ic_launcher', 'mipmap/ic_my_team'):
        if not re.search(r'\b' + re.escape(identifier) + r'(?:\s|$)', resources):
            raise ValueError(f'Resource Android tidak terdaftar: {identifier}')
        print(f'OK resource Android: {identifier}')


def main() -> None:
    parser = argparse.ArgumentParser()
    parser.add_argument('apk', type=Path)
    parser.add_argument('--aapt2', type=Path, required=True)
    args = parser.parse_args()
    verify_zip(args.apk)
    dump = subprocess.run([str(args.aapt2), 'dump', 'resources', str(args.apk)], check=True, text=True, capture_output=True)
    verify_resources(dump.stdout)


if __name__ == '__main__':
    main()
