"""Turns the raw media into the pieces the edit uses.

The bar is flipped about its own centre so the rows leave from the top, clear of
the captions. Nine rows stand for about 94 euros; the fee takes one row a year.
"""
import cv2, numpy as np, subprocess, pathlib
m = pathlib.Path(__file__).parent / "media"
S = 168                                    # flip about the bar, not the frame
def flip(im):
    im = cv2.flip(cv2.resize(im, (1080, 1920), interpolation=cv2.INTER_AREA), 0)
    return cv2.copyMakeBorder(im, S, 0, 0, 0, cv2.BORDER_REFLECT)[:1920]
F = {n: flip(cv2.imread(str(m / ("bar.png" if n == 9 else f"bar{n}.png")))) for n in range(5, 10)}
for n in F: cv2.imwrite(str(m / f"f{n}.png"), F[n])
Y = [467, 587, 719, 851, 983]              # tops of the first four rows, then the rest
EV, DUR = [.4, .9, 1.4, 1.9], 3.5          # seconds when each year's row leaves
ff = subprocess.Popen(["ffmpeg", "-y", "-v", "error", "-f", "rawvideo", "-pix_fmt", "bgr24", "-s", "1080x1920", "-r", "30", "-i", "-", "-c:v", "libx264", "-crf", "12", "-pix_fmt", "yuv420p", str(m / "filas.mp4")], stdin=subprocess.PIPE)
for k in range(int(DUR * 30)):
    t = k / 30; n = 9 - sum(t >= e for e in EV); im = F[n].copy()
    for i, e in enumerate(EV):
        u = (t - e) / .38
        if not 0 <= u < 1: continue
        y0, y1 = Y[i], Y[i + 1]; sp = F[9 - i][y0:y1, 268:812].astype(np.float32); h, w = sp.shape[:2]
        dx = 900 * u ** 2.2; dy = -14 * min(1, u * 5); a = -7 * u
        M = cv2.getRotationMatrix2D((w / 2, h / 2), a, 1); M[:, 2] += (268 + dx, y0 + dy)
        al = cv2.warpAffine(np.ones((h, w), np.float32), M, (1080, 1920)); mv = cv2.warpAffine(sp, M, (1080, 1920))
        sh = cv2.GaussianBlur(np.roll(al, (16, 10), (0, 1)), (0, 0), 9)[..., None] * .45
        im = (im * (1 - sh)) * (1 - al[..., None]) + mv * al[..., None]; im = im.clip(0, 255).astype(np.uint8)
    ff.stdin.write(im.tobytes())
ff.stdin.close(); ff.wait()
for v in ("parte", "tira"):
    subprocess.run(["ffmpeg", "-y", "-v", "error", "-i", str(m / f"{v}.mp4"), "-vf", "vflip,crop=720:1168:0:0,pad=720:1280:0:112,fillborders=top=112:mode=reflect", "-c:v", "libx264", "-crf", "12", "-c:a", "copy", str(m / f"{v}_f.mp4")], check=True)
