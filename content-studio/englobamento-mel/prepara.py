"""Builds the jar clips. Honey height is to scale: the same pixels per euro in the three jars."""
import cv2, numpy as np, subprocess, pathlib
m = pathlib.Path(__file__).parent / "media"
W, H, UP = 1080, 1920, 180
full, empty = [cv2.resize(cv2.imread(str(m / n)), (W, H), interpolation=cv2.INTER_AREA).astype(np.float32) for n in ("cheios.png", "vazios.png")]
BASE, SURF, PX = 1440, 868, .778            # inside bottom, surface in the photo, pixels per euro
JARS = [(76, 357, 216), (400, 683, 542), (725, 1009, 867)]
yy = np.arange(H, dtype=np.float32)[:, None]
ease = lambda x: (lambda x: x * x * (3 - 2 * x))(min(1, max(0, x)))
line = BASE - 560 * PX - UP
def frame(v, pour, t):
    im = empty.copy()
    g = sum(min(1, e / 560) for e in v) / 3
    im[1460:] = im[1460:] * (1 - g) + full[1460:] * g      # glow on the table
    for (a, b, c), e, p in zip(JARS, v, pour):
        if p:                                               # falling ribbon
            x = c + 5 * np.sin(yy / 90 + t * 3) * (yy / 1400); xx = np.arange(a, b, dtype=np.float32)[None]
            w = 9 - 2.5 * yy / 1400; d = (xx - x) / w
            k = np.clip((1.05 - np.abs(d)) * w, 0, 1) * (yy < BASE - e * PX) * p
            col = np.float32([10, 95, 190])[None, None] * (.75 + .5 * np.clip(1 - np.abs(d + .35), 0, 1))[..., None] + 90 * np.clip(1 - np.abs(d + .4) * 4, 0, 1)[..., None]
            im[:, a:b] = im[:, a:b] * (1 - k[..., None]) + col * k[..., None]
        if e <= 0: continue
        s = BASE - e * PX; dy = int(round(s - SURF)); f = full[:, a:b]
        cap = np.roll(f, dy, 0)
        q = np.clip((yy - s - 12) / 40, 0, 1)[..., None]; hon = cap * (1 - q) + f * q
        k = np.clip((yy - (s - 26)) / 12, 0, 1)[..., None] * min(1, e / 60) * np.clip((1486 - yy) / 14, 0, 1)[..., None]
        im[:, a:b] = im[:, a:b] * (1 - k) + hon * k
    return np.clip(np.vstack([im[UP:], np.repeat(im[-1:], UP, 0)]), 0, 255).astype(np.uint8)
def clip(name, dur, plan):
    """plan: per jar (start, seconds, euros)"""
    ff = subprocess.Popen(["ffmpeg", "-y", "-v", "error", "-f", "rawvideo", "-pix_fmt", "bgr24", "-s", f"{W}x{H}", "-r", "30", "-i", "-", "-c:v", "libx264", "-crf", "14", "-preset", "veryfast", "-pix_fmt", "yuv420p", str(m / name)], stdin=subprocess.PIPE)
    for i in range(int(dur * 30)):
        t = i / 30
        v = [e * ease((t - s) / d) for s, d, e in plan]
        p = [min(1, max(0, (t - s + .25) / .15)) * min(1, max(0, (s + d - .1 - t) / .2)) for s, d, e in plan]
        ff.stdin.write(frame(v, p, t).tobytes())
    ff.stdin.close(); assert ff.wait() == 0
if __name__ == "__main__":
    print("linha dos 560 €, y =", line, "| níveis:", [round(BASE - e * PX - UP) for e in (393.43, 536.67, 692)])
    clip("iguais.mp4", 4.2, [(.35, 1.7, 560)] * 3)
    clip("frascos.mp4", 17.6, [(3.1, 1.6, 393.43), (6.6, 1.6, 536.67), (11.1, 1.8, 692)])
