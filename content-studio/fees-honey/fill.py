"""Fill the two jars by the real numbers: height = balance / 54271 at each year. -> fill.mp4 (30 fps, 7 s)"""
import cv2,numpy as np,subprocess
S=2720/960;y=lambda v:int(round(v*S))
a=cv2.imread('a.png');b=cv2.imread('b.png')
# surface strips (from b) and the body under them, per jar: x range, strip top/bottom, body end
J=[dict(x=(y(63),y(257)),src=b,t=y(392),b=y(416),h=y(405)),dict(x=(y(286),y(479)),src=b,t=y(560),b=y(616),h=y(603))]
base,FULL=y(760),y(343)
empty=a.copy()
# empty glass: repeat the clean glass above the shallow honey downwards is not needed, honey always covers it
# use the right jar's surface ellipse for both jars, seen from above it reads the same
R=J[1];strip=b[R['t']:R['b'],R['x'][0]:R['x'][1]]
def frame(yr):
    im=empty.copy()
    for k,rate in((0,.058),(1,.045)):
        x0,x1=J[k]['x'];w=x1-x0
        H=FULL*1.0*(1+rate)**yr/ (1.058**30); s=base-H   # front surface line
        st=cv2.resize(strip,(w,strip.shape[0]));off=R['h']-R['t'];top=int(round(s-off));bot=top+strip.shape[0]
        end=y(692) if k else y(735)
        body=b[(R['b'] if k else y(430)):end,x0:x1]
        lay=im[:,x0:x1].copy();
        if bot<end: lay[bot:end]=cv2.resize(body,(w,end-bot),interpolation=cv2.INTER_AREA)
        lay[end:y(800)]=b[end:y(800),x0:x1]
        if k: lay[top:bot]=st
        else:
            t0=top+y(38); n=end-t0   # bright body, starts under the curved front line
            full=cv2.resize(body,(w,n),interpolation=cv2.INTER_AREA); lay[t0:end]=full
            u=(np.arange(w)-w/2)/(w/2); line=y(41.5)+(np.sqrt(np.maximum(0,1-u*u)))*y(8)
            mm=np.clip((line[None]-np.arange(bot-top)[:,None])/5+.5,0,1); mm=(mm*255).astype(np.uint8); mm=cv2.merge([mm]*3)
            lay[top:bot]=cv2.add(cv2.multiply(st,mm,scale=1/255),cv2.multiply(lay[top:bot],255-mm,scale=1/255))
        m=np.zeros(lay.shape[:2],np.uint8);m[top+18:y(800),8:-8]=255;m=cv2.merge([cv2.GaussianBlur(m,(0,0),5)]*3)
        im[:,x0:x1]=cv2.add(cv2.multiply(lay,m,scale=1/255),cv2.multiply(im[:,x0:x1],255-m,scale=1/255))
    return cv2.resize(im,(1080,1920),interpolation=cv2.INTER_AREA)
if __name__=='__main__':
    import sys
    if len(sys.argv)>1:
        cv2.imwrite('f.jpg',np.hstack([cv2.resize(frame(t),(432,768)) for t in(0,8,16,24,30)]));sys.exit()
    p=subprocess.Popen('ffmpeg -y -v error -f rawvideo -pix_fmt rgb24 -s 1080x1920 -r 30 -i - -c:v libx264 -crf 14 -preset veryfast -pix_fmt yuv420p fill.mp4'.split(),stdin=subprocess.PIPE)
    for i in range(211): p.stdin.write(cv2.cvtColor(frame(30*i/210),cv2.COLOR_BGR2RGB).tobytes())
    p.stdin.close();p.wait()
