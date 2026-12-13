"""Generate two original synthetic monster voices. Uses no speech samples.
Run in an empty output directory with NumPy, SciPy, SoundFile and ffmpeg installed.
"""
from pathlib import Path
from math import pi
import numpy as np
import scipy.signal as sp
import scipy.ndimage as nd
import soundfile as sf
import subprocess
SR=32000
rng=np.random.default_rng(57392)
def filtered(x,f,kind='lowpass',order=2):
    return sp.sosfilt(sp.butter(order,f,btype=kind,fs=SR,output='sos'),x)
def rms(x,s=.017):
    return np.sqrt(np.maximum(0,nd.uniform_filter1d(nd.uniform_filter1d(x*x,round(SR*s*1.2)),round(SR*s*.8)))+1e-11)
def unit(x):
    return x/np.std(x)
def reson(x,f,bw):
    rad=np.exp(-pi*bw/SR)
    a=2*rad*np.cos(2*pi*f/SR)
    b=-rad*rad
    y=np.zeros_like(x)
    g=1-a-b
    m=n=0.
    for i in range(x.size):
        y[i]=g[i]*x[i]+a[i]*m+b*n
        n,m=m,y[i]
    return y
def syllable(ho,dur,pitches,opening=1.,roughness=1.):
    t=np.arange(int(SR*dur))/SR
    u=t/dur
    def noise(): return rng.standard_normal(len(t))
    def flutter(f): return unit(filtered(noise(),f))
    def interp(vals,x=None):
        if x is None: x=np.linspace(0,1,len(vals))
        return np.interp(u,x,vals)
    # flexible glottal pressure pulse, varying onset and intonation
    f0=interp(pitches,[0,.17,.32,.54,.80,1])
    f0*=1+flutter(26)*(.03 if ho else .013)+flutter(84)*(.023 if ho else .008)
    if ho: f0*=1+.05*np.sin(2*pi*37*t+.56*flutter(13))
    n=np.cumsum(f0)/SR
    phi=n%1
    op=(.58 if ho else .652)+interp([.13,.07,-.015,.0,.07,.15])+.012*flutter(20)
    peak=op*(.689 if ho else .70)
    flow=np.where(phi<peak,(1-np.cos(pi*phi/peak))/2,np.where(phi<op,np.cos(pi/2*(phi-peak)/(op-peak)),0))
    amp=1+.058*flutter(47)
    if ho:
        amp=amp+roughness*(.4*np.cos(pi*n-.4)+.52*np.sin(2*pi*36*t+.66*flutter(13)))
    else:
        amp=amp+.07*np.sin(pi*n-.8)
    src=np.diff(flow*amp,prepend=0)
    src=unit(filtered(src,3900 if ho else 4700,order=1))
    glottal=src/rms(src,.023)
    aspir=unit(filtered(noise(),5400))*((.83+.76*flow))
    vowel=interp([0,.01,.09,.53,1,.96,.76,.35,0],[0,.15,.22,.28,.36,.5,.70,.86,1])
    h=interp([0,.47,.86,.88,.65,.38,.235,.244,.15,0],[0,.06,.125,.18,.25,.34,.48,.70,.855,1])
    mix=glottal*vowel+aspir*h
    if ho:
        freqs=[[449,494,462,364,283],[852,900,851,780,677],[2280,2330,2280,2260,2210],[2990]*5,[3670]*5,[4720]*5]
        bws=[90,102,126,182,300,400]
    else:
        freqs=[[886,954,955,911,867],[1720,1760,1740,1700,1635],[3010,3090,3030,2990,2890],[4120]*5,[4870]*5,[5700]*5]
        bws=[131,139,193,193,260,380]
    x=mix
    for i,(a,bw) in enumerate(zip(freqs,bws)):
        x=reson(x,interp(a)*opening*(1+.006*flutter(13)),bw)
    x=filtered(x,84,'highpass')
    x=unit(filtered(x,3600 if ho else 2800))
    x=x/np.maximum(.05,rms(x,.023))
    ve=interp([0,.009,.045,.39,1,.86,.47,.21,.09,0],[0,.17,.22,.27,.34,.48,.65,.75,.89,1])
    be=interp([0,.14,.33,.44,.29,.056,.05,.08,.034,0],[0,.06,.125,.18,.25,.34,.48,.70,.855,1])
    hfast=unit(filtered(filtered(aspir,450 if ho else 1050,'highpass'),2390 if ho else 3230))
    hfast=unit(reson(hfast,interp([950,970,900,814] if ho else [1740,1710,1640,1570]),450))
    x=x*(ve*.85+be*1.15) + (.155*be + .013*ve)*hfast
    x*=np.minimum(u/.05,1)*np.minimum((1-u)/.075,1)
    return x
def clip(ho):
    if ho:
        parts=[
        (.387, [116,158,181,155,140,103], .99, .93,.0,1.0),
        (.353, [114,129,145,136,107,90],1.025,1.,.331,.88),
        (.506, [108,148,185,121,84,74], .975,1.15,.627,.94)]
    else:
        parts=[
        (.351,[256,335,403,372,302,281], 1.01,1,.0,1.0),
        (.328,[313,433,467,426,349,316], 1.04,1,.287,.84),
        (.425,[328,428,458,346,279,257], .978,1,.548,.93)]
    y=np.zeros(int(SR*(parts[-1][4]+parts[-1][0]+.135)))
    for d,f,op,r,delay,a in parts:
        ix=round((delay+.018)*SR)
        x=syllable(ho,d,f,op,r)*a
        y[ix:ix+len(x)] += x
    y=y+.08*filtered(y,2200,'highpass')
    if ho: y=y+.45*filtered(y,820,'highpass',1)
    if not ho:
        y=y-.31*filtered(y,[1300,2100],'bandpass',1)
    y=np.tanh(y*(.45 if ho else .18))
    ir=rng.normal(size=round(.115*SR))*np.exp(-np.arange(round(.115*SR))/(.027*SR))
    ir[:round(.013*SR)]=0
    ir=filtered(ir,5400)
    ir=ir/np.linalg.norm(ir)*.114
    ir[0]=1
    y=sp.fftconvolve(y,ir)[:len(y)]
    y=y/np.max(np.abs(y))*.79
    return y
if __name__=='__main__':
    for ho,name in [(True,'ho-ho-ho'),(False,'ha-ha-ha')]:
        x=clip(ho)*10**((-2 if ho else -1.5)/20)
        sf.write(name+'.wav',x,SR)
        print(name, len(x)/SR, np.amax(abs(x)),20*np.log10(np.std(x)))
        subprocess.check_call(['ffmpeg','-y','-loglevel','error','-i',name+'.wav','-codec:a','libmp3lame','-b:a','112k',name+'.mp3'])
