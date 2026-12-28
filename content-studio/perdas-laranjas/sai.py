"""The four dried oranges roll out of the frame, six stay. Clean slate comes from the end of c2.mp4. -> media/sai.mp4, 2.3 s"""
import cv2,numpy as np,subprocess,sys
W,H=1080,1920;S=H/956
k=cv2.resize(cv2.imread('media/k2.png'),(W,H),interpolation=cv2.INTER_AREA)
bg=cv2.resize(cv2.imread('/tmp/last.png'),(W,H),interpolation=cv2.INTER_CUBIC)
cut=int(661*S);m=np.zeros((H,W),np.float32);m[cut:]=1;m=cv2.GaussianBlur(m,(0,0),5)[...,None]
# match the tone of the two pictures along an empty strip on the left
a=k[cut:H,20:220].reshape(-1,3).mean(0);b=bg[cut:H,20:220].reshape(-1,3).mean(0)
clean=(k*(1-m)+np.clip(bg*(a/b),0,255)*m).astype(np.uint8)
B=[(202,726),(336,725),(202,853),(335,853)];R=int(56.5*S)
yy,xx=np.mgrid[-R-40:R+41,-R-40:R+41];mask=np.clip((R-np.hypot(xx,yy))/3+.5,0,1).astype(np.float32)
sh=cv2.GaussianBlur((np.hypot(xx-22,yy-14)<R*.98).astype(np.float32),(0,0),16)*.6
def paste(im,x,y,p,al):
    h,w=al.shape;x0,y0=int(x-w//2),int(y-h//2);xa,xb=max(0,x0),min(W,x0+w);ya,yb=max(0,y0),min(H,y0+h)
    if xa>=xb:return
    A=al[ya-y0:yb-y0,xa-x0:xb-x0,None];P=p[ya-y0:yb-y0,xa-x0:xb-x0] if p is not None else 0
    im[ya:yb,xa:xb]=(im[ya:yb,xa:xb]*(1-A)+P*A).astype(np.uint8)
n=R+40;pad=cv2.copyMakeBorder(k,0,200,0,0,cv2.BORDER_REPLICATE)
cr=[pad[int(y*S)-n:int(y*S)+n+1,int(x*S)-n:int(x*S)+n+1] for x,y in B]
def frame(t):
    if t<=.25:return k
    im=clean.copy()
    for i,(x,y) in enumerate(B):
        u=max(0,t-.25-(.12 if x>300 else 0)-(.06 if y>800 else 0));d=2600*u*u
        c=cv2.warpAffine(cr[i],cv2.getRotationMatrix2D((n,n),np.degrees(d/R),1),(2*n+1,2*n+1),borderMode=cv2.BORDER_REPLICATE) if d else cr[i]
        paste(im,x*S-d,y*S,None,sh);paste(im,x*S-d,y*S,c,mask)
    return im
if len(sys.argv)>1:cv2.imwrite('/tmp/c.jpg',np.hstack([cv2.resize(frame(v),(432,768)) for v in(0,.3,.55,.75,1.4)]));sys.exit()
p=subprocess.Popen('ffmpeg -y -v error -f rawvideo -pix_fmt rgb24 -s 1080x1920 -r 30 -i - -c:v libx264 -crf 14 -preset veryfast -pix_fmt yuv420p media/sai.mp4'.split(),stdin=subprocess.PIPE)
for i in range(70):p.stdin.write(cv2.cvtColor(frame(i/30),cv2.COLOR_BGR2RGB).tobytes())
p.stdin.close();p.wait()
