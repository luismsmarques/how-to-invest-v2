#!/usr/bin/env python3
"""Render a content-studio package: python3 render.py <slug> slides|video|all

Scene length comes from <slug>/audio/1.wav, 2.wav...; without audio the video is
silent and paced at normal speaking speed. "cues" in script.json are the caption
start times in seconds within each scene; data-in / data-at in video.html work the same way. Output goes to <slug>/out (not committed).
"""
import json, pathlib, subprocess, sys
from playwright.sync_api import sync_playwright

here = pathlib.Path(__file__).resolve().parent
slug, what = sys.argv[1], (sys.argv[2:] or ["all"])[0]
src, out = here / slug, here / slug / "out"
out.mkdir(exist_ok=True)
FPS = 30

def seconds(f):
    return float(subprocess.check_output(["ffprobe", "-v", "error", "-show_entries", "format=duration", "-of", "csv=p=0", str(f)]))

with sync_playwright() as p:
    b = p.chromium.launch(executable_path="/usr/bin/google-chrome", args=["--allow-file-access-from-files"])
    if what in ("slides", "all"):
        pg = b.new_page(viewport={"width": 1080, "height": 1350})
        pg.goto((src / "slides.html").as_uri()); pg.evaluate("document.fonts.ready")
        for i, s in enumerate(pg.query_selector_all(".s"), 1):
            over = s.evaluate("e=>[...e.children].filter(c=>c.className!='f'&&c.getBoundingClientRect().bottom>e.getBoundingClientRect().bottom-125).length")
            if over: print("overflow on slide", i)
            s.screenshot(path=str(out / f"slide-{i}.png"))
    if what in ("video", "all"):
        script = json.loads((src / "script.json").read_text())
        audio = [src / "audio" / f"{i}.wav" for i in range(1, len(script) + 1)]
        voiced = all(a.exists() for a in audio)
        durs = [round((seconds(a) + .45 if voiced else len(s["voice"].split()) / 2.6 + .8) * FPS) / FPS for a, s in zip(audio, script)]
        pg = b.new_page(viewport={"width": 1080, "height": 1920})
        pg.goto((src / "video.html").as_uri()); pg.evaluate("document.fonts.ready")
        pg.evaluate("([d,c])=>setup(d,c)", [durs, [s["cues"] for s in script]])
        n = round(sum(durs) * FPS)
        cmd = ["ffmpeg", "-y", "-v", "error", "-f", "image2pipe", "-framerate", str(FPS), "-c:v", "mjpeg", "-i", "-"]
        if voiced:
            for a in audio: cmd += ["-i", str(a)]
            f = "".join(f"[{i+1}:a]aresample=48000,aformat=channel_layouts=stereo,apad=whole_dur={d}[a{i}];" for i, d in enumerate(durs))
            f += "".join(f"[a{i}]" for i in range(len(durs))) + f"concat=n={len(durs)}:v=0:a=1,loudnorm=I=-14:TP=-1.5[a]"
            cmd += ["-filter_complex", f, "-map", "0:v", "-map", "[a]", "-c:a", "aac", "-b:a", "192k"]
        cmd += ["-c:v", "libx264", "-preset", "veryfast", "-crf", "18", "-pix_fmt", "yuv420p", "-vf" if not voiced else "-filter:v", "scale=out_color_matrix=bt709:out_range=tv,format=yuv420p", "-colorspace", "bt709", "-color_primaries", "bt709", "-color_trc", "bt709", "-movflags", "+faststart", str(out / "video.mp4")]
        ff = subprocess.Popen(cmd, stdin=subprocess.PIPE)
        for k in range(n):
            pg.evaluate("t=>draw(t)", k / FPS)
            ff.stdin.write(pg.screenshot(type="jpeg", quality=92))
        ff.stdin.close()
        if ff.wait(): sys.exit("ffmpeg failed")
        print("video", "with voice" if voiced else "silent", round(sum(durs), 1), "s; scenes", durs)
    b.close()
