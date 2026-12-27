"""Two juice glasses; the right one drops from 280 to 168 euros of tax (60% of the height). -> media/copos.mp4, 2 s"""
import cv2,numpy as np,subprocess,sys
g=cv2.imread('media/g.png');S=g.shape[0]/960;y=lambda v:int(round(v*S))
x0,x1=y(306),y(492);top,bot,base=y(384),y(452),y(718);sf=y(426)
def frame(level):
    im=g.copy();col=g[:,x0:x1];d=int(round((base-y(440))*(1-level)))
    if d:
        lay=col.copy()
        lay[top:sf+d]=cv2.resize(col[top:sf],(x1-x0,sf+d-top),interpolation=cv2.INTER_CUBIC)
        lay[sf+d:bot+d]=col[sf:bot]; e=y(690)
        lay[bot+d:e]=cv2.resize(col[bot:e],(x1-x0,e-bot-d),interpolation=cv2.INTER_AREA)
        u=(np.arange(x1-x0)/(x1-x0)); m=np.zeros(col.shape[:2],np.uint8); cv2.fillPoly(m,[np.array([[y(9),top],[x1-x0-y(7),top],[x1-x0-y(17),e],[y(17.5),e]])],255)
        m=cv2.merge([cv2.GaussianBlur(m,(0,0),2.5)]*3)
        im[:,x0:x1]=cv2.add(cv2.multiply(lay,m,scale=1/255),cv2.multiply(col,255-m,scale=1/255))
    return cv2.resize(im,(1080,1920),interpolation=cv2.INTER_AREA)
if len(sys.argv)>1: cv2.imwrite('/tmp/c.jpg',np.hstack([cv2.resize(frame(v),(540,960)) for v in(1,.8,.6)]));sys.exit()
p=subprocess.Popen('ffmpeg -y -v error -f rawvideo -pix_fmt rgb24 -s 1080x1920 -r 30 -i - -c:v libx264 -crf 14 -preset veryfast -pix_fmt yuv420p media/copos.mp4'.split(),stdin=subprocess.PIPE)
for i in range(61):
    u=i/60;u=u*u*(3-2*u);p.stdin.write(cv2.cvtColor(frame(1-.4*u),cv2.COLOR_BGR2RGB).tobytes())
p.stdin.close();p.wait()
