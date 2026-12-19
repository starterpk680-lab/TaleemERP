"""Draws public/images/og-default.png (1200x630): the picture shown when a page of the
website is shared (WhatsApp, Facebook, LinkedIn, X) or previewed by search/AI tools.
Run: python3 tools/og_image.py  (needs: pip install cairocffi; font: Inter)."""
import math
import cairocffi as cairo

W, H = 1200, 630
OUT = 'public/images/og-default.png'
FONT = 'Inter'

s = cairo.ImageSurface(cairo.FORMAT_ARGB32, W, H)
c = cairo.Context(s)

# Background: deep green diagonal gradient (brand colours from favicon.svg)
g = cairo.LinearGradient(0, 0, W, H)
g.add_color_stop_rgb(0, 0x0b / 255, 0x7a / 255, 0x5c / 255)
g.add_color_stop_rgb(1, 0x05 / 255, 0x3d / 255, 0x2e / 255)
c.set_source(g)
c.paint()

# Soft circles for depth
for (x, y, r, a) in [(1050, 80, 260, 0.07), (1120, 560, 200, 0.05), (80, 600, 180, 0.05)]:
    c.arc(x, y, r, 0, 2 * math.pi)
    c.set_source_rgba(1, 1, 1, a)
    c.fill()


def rounded(x, y, w, h, r):
    c.new_sub_path()
    c.arc(x + w - r, y + r, r, -math.pi / 2, 0)
    c.arc(x + w - r, y + h - r, r, 0, math.pi / 2)
    c.arc(x + r, y + h - r, r, math.pi / 2, math.pi)
    c.arc(x + r, y + r, r, math.pi, 3 * math.pi / 2)
    c.close_path()


# Logo mark (same drawing as favicon.svg, scaled from 64 to 112)
mx, my, k = 80, 84, 112 / 64
rounded(mx, my, 112, 112, 16 * k)
c.set_source_rgb(1, 1, 1)
c.fill()
c.save()
c.translate(mx, my)
c.scale(k, k)
c.set_source_rgb(0x0b / 255, 0x7a / 255, 0x5c / 255)
c.set_line_width(3.4)
c.set_line_join(cairo.LINE_JOIN_ROUND)
c.set_line_cap(cairo.LINE_CAP_ROUND)
c.move_to(32, 20)
c.curve_to(27.4, 16.8, 21.6, 16, 16, 16.6)
c.line_to(16, 42.8)
c.curve_to(21.6, 42.2, 27.4, 43, 32, 46.2)
c.curve_to(36.6, 43, 42.4, 42.2, 48, 42.8)
c.line_to(48, 16.6)
c.curve_to(42.4, 16, 36.6, 16.8, 32, 20)
c.close_path()
c.stroke()
c.move_to(32, 20)
c.line_to(32, 46)
c.stroke()
c.arc(32, 12.5, 3, 0, 2 * math.pi)
c.set_source_rgb(0xfb / 255, 0xbf / 255, 0x24 / 255)
c.fill()
c.restore()


def text(t, x, y, size, weight=cairo.FONT_WEIGHT_BOLD, rgba=(1, 1, 1, 1)):
    c.select_font_face(FONT, cairo.FONT_SLANT_NORMAL, weight)
    c.set_font_size(size)
    c.set_source_rgba(*rgba)
    c.move_to(x, y)
    c.show_text(t)
    return c.text_extents(t)


# Wordmark next to the logo
e = text('Taleem', 218, 158, 64)
text('ERP', 218 + e[4], 158, 64, rgba=(0xfb / 255, 0xbf / 255, 0x24 / 255, 1))

# Headline
text('School & Academy', 80, 318, 76)
text('Management Software', 80, 408, 76)
text('for schools, academies, coaching and tuition centres in Pakistan', 80, 468, 28, cairo.FONT_WEIGHT_NORMAL, (1, 1, 1, 0.85))

# Feature chips
x = 80
for label in ['Admissions', 'Attendance', 'Fees', 'Exams', 'Staff & payroll', 'Parent portal']:
    c.select_font_face(FONT, cairo.FONT_SLANT_NORMAL, cairo.FONT_WEIGHT_BOLD)
    c.set_font_size(22)
    w = c.text_extents(label)[4] + 36
    rounded(x, 520, w, 48, 24)
    c.set_source_rgba(1, 1, 1, 0.14)
    c.fill_preserve()
    c.set_source_rgba(1, 1, 1, 0.35)
    c.set_line_width(1.5)
    c.stroke()
    text(label, x + 18, 552, 22)
    x += w + 12

s.write_to_png(OUT)
print('wrote', OUT)
