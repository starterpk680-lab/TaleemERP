"""Draws the email illustrations for TaleemERP (public/images/email/*.png).

Flat, friendly, in the brand greens, on a soft blob, like the reference concept.
Saved at 2x (560x320) and shown at 280x160 so they stay sharp on phones.
Run: python3 email_art.py <out_dir>
"""
import math
import sys
import cairocffi as cairo

W, H, S = 280, 160, 2
DEEP = (0x0b / 255, 0x7a / 255, 0x5c / 255)
MID = (0x14 / 255, 0x9e / 255, 0x76 / 255)
LIGHT = (0x22 / 255, 0xc5 / 255, 0x8b / 255)
SOFT = (0xe6 / 255, 0xf6 / 255, 0xef / 255)
SOFT2 = (0xd3 / 255, 0xef / 255, 0xe3 / 255)
WHITE = (1, 1, 1)
AMBER = (0xf5 / 255, 0x9e / 255, 0x0b / 255)
INK = (0x0f / 255, 0x17 / 255, 0x2a / 255)


def surface():
    s = cairo.ImageSurface(cairo.FORMAT_ARGB32, W * S, H * S)
    c = cairo.Context(s)
    c.scale(S, S)
    c.set_antialias(cairo.ANTIALIAS_BEST)
    return s, c


def rrect(c, x, y, w, h, r):
    c.new_sub_path()
    c.arc(x + w - r, y + r, r, -math.pi / 2, 0)
    c.arc(x + w - r, y + h - r, r, 0, math.pi / 2)
    c.arc(x + r, y + h - r, r, math.pi / 2, math.pi)
    c.arc(x + r, y + r, r, math.pi, 3 * math.pi / 2)
    c.close_path()


def blob(c):
    # Soft organic shape behind the object.
    c.set_source_rgb(*SOFT)
    c.move_to(70, 40)
    c.curve_to(105, 6, 175, 0, 210, 28)
    c.curve_to(250, 58, 258, 112, 222, 138)
    c.curve_to(186, 162, 110, 160, 74, 140)
    c.curve_to(34, 118, 36, 72, 70, 40)
    c.fill()
    # Little sparkle dashes, top right.
    c.set_source_rgb(*MID)
    c.set_line_width(3)
    c.set_line_cap(cairo.LINE_CAP_ROUND)
    for x1, y1, x2, y2 in [(214, 22, 214, 34), (226, 40, 236, 32), (230, 52, 242, 52)]:
        c.move_to(x1, y1)
        c.line_to(x2, y2)
        c.stroke()


def badge(c, x, y, r, colour, kind):
    c.set_source_rgb(*colour)
    c.arc(x, y, r, 0, 2 * math.pi)
    c.fill()
    c.set_source_rgb(*WHITE)
    c.set_line_width(r * 0.22)
    c.set_line_cap(cairo.LINE_CAP_ROUND)
    c.set_line_join(cairo.LINE_JOIN_ROUND)
    if kind == 'check':
        c.move_to(x - r * 0.42, y + r * 0.02)
        c.line_to(x - r * 0.1, y + r * 0.34)
        c.line_to(x + r * 0.45, y - r * 0.3)
        c.stroke()
    elif kind == 'alert':
        c.move_to(x, y - r * 0.45)
        c.line_to(x, y + r * 0.1)
        c.stroke()
        c.arc(x, y + r * 0.42, r * 0.11, 0, 2 * math.pi)
        c.fill()
    elif kind == 'pause':
        c.move_to(x - r * 0.22, y - r * 0.4)
        c.line_to(x - r * 0.22, y + r * 0.4)
        c.move_to(x + r * 0.22, y - r * 0.4)
        c.line_to(x + r * 0.22, y + r * 0.4)
        c.stroke()
    elif kind == 'info':
        c.arc(x, y - r * 0.42, r * 0.11, 0, 2 * math.pi)
        c.fill()
        c.move_to(x, y - r * 0.12)
        c.line_to(x, y + r * 0.45)
        c.stroke()


def envelope(c, mark='check'):
    blob(c)
    # Back of envelope
    c.set_source_rgb(*MID)
    rrect(c, 88, 62, 104, 72, 8)
    c.fill()
    # Letter
    c.set_source_rgb(*WHITE)
    rrect(c, 100, 34, 80, 70, 6)
    c.fill()
    c.set_source_rgb(*SOFT2)
    rrect(c, 100, 34, 80, 70, 6)
    c.set_line_width(1.5)
    c.stroke()
    badge(c, 140, 66, 17, DEEP, mark)
    # Front flaps
    c.set_source_rgb(*LIGHT)
    c.move_to(88, 74)
    c.line_to(140, 108)
    c.line_to(192, 74)
    c.line_to(192, 126)
    c.curve_to(192, 131, 188, 134, 184, 134)
    c.line_to(96, 134)
    c.curve_to(92, 134, 88, 131, 88, 126)
    c.close_path()
    c.fill()
    c.set_source_rgba(*DEEP, 0.35)
    c.set_line_width(1.6)
    c.move_to(90, 132)
    c.line_to(132, 103)
    c.move_to(190, 132)
    c.line_to(148, 103)
    c.stroke()


def lock(c):
    blob(c)
    # Shackle
    c.set_source_rgb(*DEEP)
    c.set_line_width(10)
    c.arc(140, 70, 22, math.pi, 2 * math.pi)
    c.move_to(118, 70)
    c.line_to(118, 82)
    c.move_to(162, 70)
    c.line_to(162, 82)
    c.stroke()
    # Body
    c.set_source_rgb(*LIGHT)
    rrect(c, 104, 78, 72, 56, 10)
    c.fill()
    c.set_source_rgb(*WHITE)
    c.arc(140, 100, 8, 0, 2 * math.pi)
    c.fill()
    c.rectangle(137, 104, 6, 14)
    c.fill()
    # Key
    c.save()
    c.translate(196, 112)
    c.rotate(-0.6)
    c.set_source_rgb(*AMBER)
    c.arc(0, 0, 11, 0, 2 * math.pi)
    c.fill()
    c.set_source_rgb(*SOFT)
    c.arc(0, 0, 4.5, 0, 2 * math.pi)
    c.fill()
    c.set_source_rgb(*AMBER)
    c.rectangle(9, -3.5, 30, 7)
    c.rectangle(29, 3, 5, 7)
    c.rectangle(36, 3, 3, 5)
    c.fill()
    c.restore()


def receipt(c, mark):
    blob(c)
    c.set_source_rgb(*WHITE)
    c.move_to(108, 28)
    c.line_to(172, 28)
    c.line_to(172, 136)
    for i in range(8):  # zig-zag bottom
        x = 172 - (i + 0.5) * 8
        c.line_to(x, 130 if i % 2 == 0 else 136)
    c.line_to(108, 136)
    c.close_path()
    c.fill_preserve()
    c.set_source_rgb(*SOFT2)
    c.set_line_width(1.5)
    c.stroke()
    c.set_source_rgb(*SOFT2)
    for i, w in enumerate([44, 32, 40, 26]):
        rrect(c, 118, 44 + i * 13, w, 6, 3)
        c.fill()
    c.set_source_rgb(*DEEP)
    rrect(c, 118, 100, 22, 8, 3)
    c.fill()
    badge(c, 176, 112, 18, DEEP if mark == 'check' else AMBER, mark)


def calendar(c, mark):
    blob(c)
    c.set_source_rgb(*WHITE)
    rrect(c, 96, 40, 88, 88, 10)
    c.fill()
    c.set_source_rgb(*LIGHT)
    c.new_sub_path()
    c.arc(106, 50, 10, math.pi, 3 * math.pi / 2)
    c.arc(174, 50, 10, 3 * math.pi / 2, 2 * math.pi)
    c.line_to(184, 64)
    c.line_to(96, 64)
    c.close_path()
    c.fill()
    c.set_source_rgb(*DEEP)
    for x in (118, 162):
        rrect(c, x - 3, 32, 6, 16, 3)
        c.fill()
    c.set_source_rgb(*SOFT2)
    for row in range(3):
        for col in range(4):
            rrect(c, 106 + col * 18, 72 + row * 16, 12, 10, 2)
            c.fill()
    c.set_source_rgb(*MID)
    rrect(c, 124, 88, 12, 10, 2)
    c.fill()
    badge(c, 186, 118, 18, AMBER if mark != 'check' else DEEP, mark)


def bell(c):
    blob(c)
    c.set_source_rgb(*LIGHT)
    c.move_to(140, 38)
    c.curve_to(112, 38, 106, 62, 106, 84)
    c.curve_to(106, 100, 98, 108, 92, 114)
    c.line_to(188, 114)
    c.curve_to(182, 108, 174, 100, 174, 84)
    c.curve_to(174, 62, 168, 38, 140, 38)
    c.fill()
    c.set_source_rgb(*DEEP)
    c.arc(140, 122, 10, 0, math.pi)
    c.fill()
    c.arc(140, 36, 5, 0, 2 * math.pi)
    c.fill()
    badge(c, 178, 50, 13, AMBER, 'info')


def wave(path):
    w, h = 600, 56
    s = cairo.ImageSurface(cairo.FORMAT_ARGB32, w * S, h * S)
    c = cairo.Context(s)
    c.scale(S, S)
    c.set_source_rgb(*SOFT)
    c.move_to(0, 30)
    c.curve_to(150, 6, 300, 52, 450, 26)
    c.curve_to(520, 14, 570, 14, 600, 20)
    c.line_to(600, 56)
    c.line_to(0, 56)
    c.close_path()
    c.fill()
    c.set_source_rgb(*SOFT2)
    c.move_to(0, 42)
    c.curve_to(180, 22, 330, 62, 600, 36)
    c.line_to(600, 56)
    c.line_to(0, 56)
    c.close_path()
    c.fill()
    s.write_to_png(path)


def help_icon(path):
    s = cairo.ImageSurface(cairo.FORMAT_ARGB32, 48 * S, 48 * S)
    c = cairo.Context(s)
    c.scale(S, S)
    c.set_source_rgb(*DEEP)
    c.set_line_width(2.6)
    c.set_line_join(cairo.LINE_JOIN_ROUND)
    # Speech bubble with a question mark
    c.move_to(10, 10)
    c.line_to(38, 10)
    c.curve_to(41, 10, 42, 11, 42, 14)
    c.line_to(42, 30)
    c.curve_to(42, 33, 41, 34, 38, 34)
    c.line_to(22, 34)
    c.line_to(14, 41)
    c.line_to(15, 34)
    c.line_to(10, 34)
    c.curve_to(7, 34, 6, 33, 6, 30)
    c.line_to(6, 14)
    c.curve_to(6, 11, 7, 10, 10, 10)
    c.close_path()
    c.stroke()
    c.set_line_cap(cairo.LINE_CAP_ROUND)
    c.arc(24, 19, 4.5, math.pi * 1.05, math.pi * 2.25)
    c.line_to(24, 25)
    c.stroke()
    c.arc(24, 29.5, 1.6, 0, 2 * math.pi)
    c.fill()
    s.write_to_png(path)


ART = {
    'mail-check': lambda c: envelope(c, 'check'),
    'lock': lock,
    'receipt-check': lambda c: receipt(c, 'check'),
    'receipt-alert': lambda c: receipt(c, 'alert'),
    'calendar-alert': lambda c: calendar(c, 'alert'),
    'calendar-pause': lambda c: calendar(c, 'pause'),
    'mail-info': lambda c: envelope(c, 'info'),
    'bell': bell,
}

if __name__ == '__main__':
    out = sys.argv[1]
    for name, draw in ART.items():
        s, c = surface()
        draw(c)
        s.write_to_png(f'{out}/{name}.png')
    wave(f'{out}/wave.png')
    help_icon(f'{out}/help.png')
    print('done')
