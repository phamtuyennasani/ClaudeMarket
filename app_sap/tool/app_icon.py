"""Tạo icon app cho iOS và Android từ hai ảnh nguồn trong assets/app_icon/.

- icon.png: 1024 × 1024, lá trắng trên nền xanh, tràn viền (iOS tự bo góc).
- foreground.png: 1024 × 1024, chỉ có lá trắng trên nền trong, nằm trong vùng an toàn
  của icon thích ứng Android (lá rộng khoảng 37% ảnh).

Chạy trong thư mục app_sap (cần Pillow: pip install Pillow):

    python3 tool/app_icon.py

Không dùng flutter_launcher_icons vì bản mới của gói này buộc hạ
vector_graphics_compiler (flutter_svg dùng lúc chạy) xuống bản cũ.
"""

import json
from pathlib import Path

from PIL import Image, ImageDraw

ROOT = Path(__file__).resolve().parent.parent
SRC = ROOT / 'assets' / 'app_icon'
IOS = ROOT / 'ios' / 'Runner' / 'Assets.xcassets' / 'AppIcon.appiconset'
RES = ROOT / 'android' / 'app' / 'src' / 'main' / 'res'

# Màu nền icon thích ứng Android, khớp nền chuyển của icon.png (AppColors.primary → primaryText).
BG_TOP = '#0D8558'
BG_BOTTOM = '#0B6B47'

# Cỡ theo mật độ màn Android: icon cũ 48 dp, icon thích ứng 108 dp.
DENSITIES = {'mdpi': 1, 'hdpi': 1.5, 'xhdpi': 2, 'xxhdpi': 3, 'xxxhdpi': 4}


def resized(img: Image.Image, px: int) -> Image.Image:
    return img.resize((px, px), Image.LANCZOS)


def rounded(img: Image.Image, radius_ratio: float = 0.2) -> Image.Image:
    """Bo góc cho icon Android cũ (dưới Android 8 máy không tự bo)."""
    size = img.size[0] * 4
    mask = Image.new('L', (size, size), 0)
    ImageDraw.Draw(mask).rounded_rectangle(
        (0, 0, size - 1, size - 1), radius=int(size * radius_ratio), fill=255
    )
    out = img.convert('RGBA')
    out.putalpha(mask.resize(img.size, Image.LANCZOS))
    return out


def ios(icon: Image.Image) -> None:
    contents = json.loads((IOS / 'Contents.json').read_text())
    # Apple từ chối icon có kênh trong suốt.
    flat = icon.convert('RGB')
    for item in contents['images']:
        points = float(item['size'].split('x')[0])
        scale = int(item['scale'].rstrip('x'))
        resized(flat, round(points * scale)).save(IOS / item['filename'])
    print(f"iOS: {len(contents['images'])} ảnh")


def android(icon: Image.Image, foreground: Image.Image) -> None:
    legacy = rounded(icon)
    for name, ratio in DENSITIES.items():
        mipmap = RES / f'mipmap-{name}'
        drawable = RES / f'drawable-{name}'
        mipmap.mkdir(exist_ok=True)
        drawable.mkdir(exist_ok=True)
        resized(legacy, round(48 * ratio)).save(mipmap / 'ic_launcher.png')
        resized(foreground, round(108 * ratio)).save(drawable / 'ic_launcher_foreground.png')

    anydpi = RES / 'mipmap-anydpi-v26'
    anydpi.mkdir(exist_ok=True)
    (anydpi / 'ic_launcher.xml').write_text(
        '<?xml version="1.0" encoding="utf-8"?>\n'
        '<!-- Tạo bởi tool/app_icon.py. Android 8 trở lên tự cắt theo hình của máy;\n'
        '     monochrome là icon một màu khi người dùng bật icon theo chủ đề (Android 13+). -->\n'
        '<adaptive-icon xmlns:android="http://schemas.android.com/apk/res/android">\n'
        '    <background android:drawable="@drawable/ic_launcher_background"/>\n'
        '    <foreground android:drawable="@drawable/ic_launcher_foreground"/>\n'
        '    <monochrome android:drawable="@drawable/ic_launcher_foreground"/>\n'
        '</adaptive-icon>\n'
    )
    (RES / 'drawable' / 'ic_launcher_background.xml').write_text(
        '<?xml version="1.0" encoding="utf-8"?>\n'
        '<!-- Tạo bởi tool/app_icon.py: nền xanh chuyển nhẹ như icon iOS. -->\n'
        '<shape xmlns:android="http://schemas.android.com/apk/res/android" android:shape="rectangle">\n'
        f'    <gradient android:angle="270" android:startColor="{BG_TOP}" android:endColor="{BG_BOTTOM}"/>\n'
        '</shape>\n'
    )
    print(f'Android: {len(DENSITIES)} mật độ, icon thích ứng và icon cũ')


def main() -> None:
    icon = Image.open(SRC / 'icon.png')
    foreground = Image.open(SRC / 'foreground.png').convert('RGBA')
    assert icon.size == (1024, 1024) and foreground.size == (1024, 1024), 'Ảnh nguồn phải 1024 × 1024'
    ios(icon)
    android(icon, foreground)


if __name__ == '__main__':
    main()
