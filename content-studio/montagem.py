#!/usr/bin/env python3
"""Cut a reel: footage + overlay.html + narration + music.

python3 montagem.py <slug> stills 1.0 4.5 ...   look at moments first
python3 montagem.py <slug>                       full render to <slug>/out/video.mp4
<slug>/edit.py defines CUTS, AUDIO, END; media sits in <slug>/media (not committed).
"""
import pathlib, runpy, subprocess, sys
import cv2, numpy as np
from playwright.sync_api import sync_playwright

here = pathlib.Path(__file__).resolve().parent
src = here / sys.argv[1]
stills = [float(x) for x in sys.argv[3:]]
ed = runpy.run_path(str(src / "edit.py"))
CUTS, AUDIO, END = ed["CUTS"], ed["AUDIO"], ed["END"]
media, out, W, H, FPS = src / "media", src / "out", 1080, 1920, 30
out.mkdir(exist_ok=True)
clips = {}
def clip(name):
    if name not in clips:
        clips.clear()                      # one clip in memory at a time
        if name.endswith(".png"):
            clips[name] = ([cv2.imread(str(media / name))], 1)
        else:
            c = cv2.VideoCapture(str(media / name)); f = []
            while True:
                ok, im = c.read()
                if not ok: break
                f.append(im)
            clips[name] = (f, c.get(cv2.CAP_PROP_FPS))
    return clips[name]
ease = lambda x: x * x * (3 - 2 * x)
def background(t):
    a, b, name, t0, speed, z0, z1, p0, p1 = next(c for c in reversed(CUTS) if t >= c[0])
    f, fps = clip(name)
    im = f[min(len(f) - 1, max(0, int((t0 + (t - a) * speed) * fps)))] if len(f) > 1 else f[0]
    h, w = im.shape[:2]; u = ease(min(1, (t - a) / (b - a)))
    z = (z0 + (z1 - z0) * u) * max(W / w, H / h)
    cx, cy = [(p0[i] + (p1[i] - p0[i]) * u) for i in (0, 1)]
    vw, vh = W / z, H / z
    x = min(max(cx * w - vw / 2, 0), w - vw); y = min(max(cy * h - vh / 2, 0), h - vh)
    return cv2.warpAffine(im, np.float32([[z, 0, -x * z], [0, z, -y * z]]), (W, H), flags=cv2.INTER_CUBIC, borderMode=cv2.BORDER_REPLICATE)
def compose(pg, t):
    pg.evaluate("t=>draw(t)", t)
    o = cv2.imdecode(np.frombuffer(pg.screenshot(type="png", omit_background=True), np.uint8), cv2.IMREAD_UNCHANGED)
    a = cv2.merge([o[:, :, 3]] * 3)
    return cv2.add(cv2.multiply(background(t), cv2.bitwise_not(a), scale=1 / 255), cv2.multiply(o[:, :, :3], a, scale=1 / 255))
with sync_playwright() as p:
    b = p.chromium.launch(executable_path="/usr/bin/google-chrome", args=["--allow-file-access-from-files"])
    pg = b.new_page(viewport={"width": W, "height": H}); pg.goto((src / "overlay.html").as_uri()); pg.evaluate("document.fonts.ready")
    if stills:
        cv2.imwrite(str(out / "stills.jpg"), cv2.vconcat([cv2.hconcat([cv2.resize(compose(pg, t), (360, 640), interpolation=cv2.INTER_AREA) for t in stills[i:i + 6]]) for i in range(0, len(stills), 6)]))
        sys.exit()
    ins, fl = [], []
    for i, (name, at, start, dur, gain, tempo) in enumerate(AUDIO):
        ins += ["-i", str(media / name)]
        fl.append(f"[{i+1}:a]atrim={start}:{start+dur},asetpts=PTS-STARTPTS,atempo={tempo},aresample=48000,aformat=channel_layouts=stereo,afade=t=in:d=0.02,volume={gain},adelay={int(at*1000)}:all=1[s{i}]")
    n = len(AUDIO); fl.append("".join(f"[s{i}]" for i in range(n)) + f"amix=inputs={n}:normalize=0,atrim=0:{END},afade=t=out:st={END-.5}:d=0.5,loudnorm=I=-14:TP=-1.5[a]")
    ff = subprocess.Popen(["ffmpeg", "-y", "-v", "error", "-f", "rawvideo", "-pix_fmt", "rgb24", "-s", f"{W}x{H}", "-r", str(FPS), "-i", "-", *ins, "-filter_complex", ";".join(fl), "-map", "0:v", "-map", "[a]", "-c:v", "libx264", "-preset", "veryfast", "-crf", "19", "-pix_fmt", "yuv420p", "-c:a", "aac", "-b:a", "192k", "-ar", "48000", "-t", str(END), "-movflags", "+faststart", str(out / "tmp.mp4")], stdin=subprocess.PIPE)
    for k in range(int(END * FPS)):
        ff.stdin.write(cv2.cvtColor(compose(pg, k / FPS), cv2.COLOR_BGR2RGB).tobytes())
    ff.stdin.close()
    if ff.wait(): sys.exit("ffmpeg failed")
    (out / "tmp.mp4").rename(out / "video.mp4")
