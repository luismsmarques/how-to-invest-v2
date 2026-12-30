"""Builds the pie clips. Each slice is cut at its exact share: 54 deg = 15%, 46.8 deg = 13%, 108 deg = 30%."""
import cv2, numpy as np, subprocess, pathlib
m = pathlib.Path(__file__).parent / "media"
W, H, S = 1080, 1920, 1080
full, empty = [cv2.resize(cv2.imread(str(m / n)), (W, H), interpolation=cv2.INTER_AREA).astype(np.float32) for n in ("pie.png", "vazio.png")]
C, R = (539, 960), 428
yy, xx = np.mgrid[0:H, 0:W].astype(np.float32)
rad = np.hypot(xx - C[0], yy - C[1]); ang = np.degrees(np.arctan2(xx - C[0], C[1] - yy)) % 360
def sector(a0, a1):
    """Soft mask of a slice, clockwise from 12 o'clock."""
    th = np.radians(ang)
    d0 = rad * np.sin(np.radians((ang - a0 + 180) % 360 - 180).clip(-np.pi / 2, np.pi / 2)); d1 = rad * np.sin(np.radians((a1 - ang + 180) % 360 - 180).clip(-np.pi / 2, np.pi / 2))
    wob = 1.6 * np.sin(rad / 9) + 1.1 * np.sin(rad / 4.3)      # crumbly edge
    inn = np.minimum(d0, d1) if a1 - a0 <= 180 else np.maximum(d0, d1)
    return np.clip(np.minimum(inn + wob, R - rad) + .5, 0, 1).astype(np.float32)
pie = np.clip(R - rad, 0, 1)
def shift(a, dx, dy): return cv2.warpAffine(a, np.float32([[1, 0, dx], [0, 1, dy]]), (W, H))
def plate(slices):
    """slices: (a0, a1, u) with u from 0 (in place) to 1 (gone)."""
    rest = pie.copy(); ms = []
    for a0, a1, u in slices:
        if u <= 0: continue
        s = sector(a0, a1); rest = rest * (1 - sector(a0 - (1.5 if a0 else 0), a1))   # overlap: no crumbs left between slices
        if u < 1: ms.append((s * pie, np.radians((a0 + a1) / 2), u))
    sh = cv2.GaussianBlur(shift(rest, 16, 22), (0, 0), 11) * .6
    im = empty * (1 - sh * pie)[..., None]
    inner = np.clip(cv2.GaussianBlur(rest, (0, 0), 3) * 2, 0, 1)    # filling along the cut
    cut = np.clip(shift(rest, 7, 11) - rest, 0, 1) * pie
    im = im * (1 - cut[..., None]) + np.float32([38, 92, 168]) * cut[..., None] * (.75 + .25 * np.sin(rad / 5) * np.sin(rad / 13))[..., None]
    im = im * (1 - rest[..., None]) + full * rest[..., None]
    fly = []
    for s, a, u in ms:
        d = 1150 * u ** 2.1; fly.append((s, full * s[..., None], d * np.sin(a), -d * np.cos(a)))
    return im, fly
top = full[:430]; cloth = np.vstack([top, top[::-1], top, top[::-1], top])[:H]      # linen without the dish
def place(plate_, s, cx, cy, canvas):
    im, fly = plate_
    M = np.float32([[s, 0, cx - s * C[0]], [0, s, cy - s * C[1]]]); w = lambda a, M: cv2.warpAffine(a, M, (W, H), flags=cv2.INTER_AREA)
    k = w(np.clip((560 - rad) / 70, 0, 1).astype(np.float32), M)[..., None]
    out = canvas * (1 - k) + cv2.warpAffine(im, M, (W, H), flags=cv2.INTER_AREA, borderMode=cv2.BORDER_REPLICATE) * k
    for al, mv, dx, dy in fly:
        F = M.copy(); F[:, 2] += (dx, dy); G = F.copy(); G[:, 2] += (18, 26)
        out = out * (1 - (cv2.GaussianBlur(w(al, G), (0, 0), 13) * .5)[..., None])
        out = out * (1 - w(al, F)[..., None]) + w(mv, F)
    return out
def enc(name, dur, fn):
    p = subprocess.Popen(["ffmpeg", "-y", "-v", "error", "-f", "rawvideo", "-pix_fmt", "bgr24", "-s", f"{W}x{H}", "-r", "30", "-i", "-", "-c:v", "libx264", "-crf", "12", "-pix_fmt", "yuv420p", str(m / name)], stdin=subprocess.PIPE)
    for k in range(int(dur * 30)): p.stdin.write(fn(k / 30).clip(0, 255).astype(np.uint8).tobytes())
    p.stdin.close(); assert p.wait() == 0
cache = {}
def P(*s):
    if s not in cache: 
        if len(cache) > 12: cache.clear()
        cache[s] = plate(s)
    return cache[s]
go = lambda t, t0, d=.55: round(float(np.clip((t - t0) / d, 0, 1)), 4)
def ring(im, sweep, s, cx, cy):
    if sweep <= 0: return im
    o = im.copy(); cv2.ellipse(o, (int(cx), int(cy)), (int(458 * s), int(458 * s)), 0, -90, -90 + sweep, (94, 107, 255), 22, cv2.LINE_AA); return o
def single(ev, rg=None):
    def f(t):
        im = place(P(*[(a0, a1, go(t, e)) for a0, a1, e in ev]), .9, 540, 890, cloth)
        return ring(im, 100.8 * go(t, rg, .8), .9, 540, 890) if rg is not None else im
    return f
def two(ea, eb):
    def f(t):
        c = place(P((0, 100.8, go(t, ea))), .52, 283, 830, cloth)
        return place(P((0, 154.8, go(t, eb))), .52, 797, 830, c)
    return f
if __name__ == "__main__":
    enc("duas.mp4", 5.7, two(4.4 - 1.9, 6.4 - 1.9))
    enc("com.mp4", 12.6, single([(0, 54, 12.5 - 7.45), (54, 100.8, 18.5 - 7.45)], 15.33 - 7.45))
    enc("sem.mp4", 8.6, single([(0, 108, 23.12 - 19.9), (108, 154.8, 26.5 - 19.9)]))
