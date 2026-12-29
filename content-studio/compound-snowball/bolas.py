#!/usr/bin/env python3
"""Snowballs to scale: volume = balance of $10,000 at 6% a year, so diameter = cube root.
Writes media/grow.mp4 (year = 5 x seconds) and media/row.png (start, 10, 20, 30 years)."""
import cv2, numpy as np, pathlib
m = pathlib.Path(__file__).parent / "media"
W, H = 1080, 1920
rd = lambda n: cv2.resize(cv2.imread(str(m / n)), (W, H), interpolation=cv2.INTER_AREA)
ball, bg = rd("k2.png"), rd("k2e.png")
CX, CY, R = 541, 1054, 362
g = np.full((H, W), cv2.GC_BGD, np.uint8)
cv2.circle(g, (CX, CY), R + 20, cv2.GC_PR_FGD, -1); cv2.circle(g, (CX, CY), R - 40, cv2.GC_FGD, -1)
cv2.grabCut(ball, g, None, np.zeros((1, 65)), np.zeros((1, 65)), 4, cv2.GC_INIT_WITH_MASK)
a = np.where((g == 1) | (g == 3), 255, 0).astype(np.uint8)
n, l, s, _ = cv2.connectedComponentsWithStats(a); a = np.where(l == 1 + s[1:, 4].argmax(), 255, 0).astype(np.uint8)
a = cv2.GaussianBlur(cv2.erode(a, np.ones((3, 3), np.uint8)), (0, 0), 1.2)
x, y, w, h = cv2.boundingRect((a > 127).astype(np.uint8)); print("ball", x, y, w, h)
bot, mid = y + h, x + w / 2
def place(im, d, cx, base):
    z = d / w
    M = np.float32([[z, 0, cx - mid * z], [0, z, base - bot * z]])
    sh = np.zeros((H // 4, W // 4), np.uint8)
    cv2.ellipse(sh, (int((cx + d * .16) / 4), int((base - d * .03) / 4)), (int(d * .47 / 4), max(2, int(d * .075 / 4))), 0, 0, 360, 215, -1)
    sh = cv2.resize(cv2.GaussianBlur(sh, (0, 0), max(1.5, d * .035 / 4)), (W, H))
    im = cv2.multiply(im, cv2.merge([255 - sh] * 3), scale=1 / 255)
    f = cv2.INTER_AREA if z < .7 else cv2.INTER_CUBIC
    A = cv2.merge([cv2.warpAffine(a, M, (W, H), flags=f)] * 3); B = cv2.warpAffine(ball, M, (W, H), flags=f)
    return cv2.add(cv2.multiply(im, 255 - A, scale=1 / 255), cv2.multiply(B, A, scale=1 / 255))
dia = lambda yr, d0: d0 * 1.06 ** (yr / 3)
if __name__ == "__main__":
    v = cv2.VideoWriter(str(m / "grow.mp4"), cv2.VideoWriter_fourcc(*"mp4v"), 60, (W, H))
    for i in range(361): v.write(place(bg, dia(i / 12, 430), 540, 1290))
    v.release()
    im, gap, d0 = bg, 22, (1000 - 66) / sum(dia(k, 1) for k in (0, 10, 20, 30)); cx = 40
    for k in (0, 10, 20, 30):
        d = dia(k, d0); im = place(im, d, cx + d / 2, 1230); print(k, round(10000 * 1.06 ** k), round(cx + d / 2), round(d)); cx += d + gap
    cv2.imwrite(str(m / "row.png"), im)
    cv2.imwrite("/tmp/b.jpg", cv2.resize(cv2.hconcat([place(bg, dia(k, 430), 540, 1290) for k in (0, 10, 20, 30)] + [im]), (1500, 533), interpolation=cv2.INTER_AREA))
