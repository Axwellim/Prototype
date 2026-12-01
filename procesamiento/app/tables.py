"""Detectar rejillas de tablas en la imagen, independientemente del texto OCR."""
import cv2
import numpy as np


def detect_tables(image):
    sample=image.convert('L');sample.thumbnail((1400,1800))
    gray=np.asarray(sample)
    ink=cv2.adaptiveThreshold(gray,255,cv2.ADAPTIVE_THRESH_GAUSSIAN_C,cv2.THRESH_BINARY_INV,41,9)
    horizontal=cv2.morphologyEx(ink,cv2.MORPH_OPEN,np.ones((1,max(25,sample.width//25)),np.uint8))
    vertical=cv2.morphologyEx(ink,cv2.MORPH_OPEN,np.ones((max(30,sample.height//35),1),np.uint8))
    grid=cv2.dilate(cv2.bitwise_or(horizontal,vertical),np.ones((3,3),np.uint8))
    contours,_=cv2.findContours(grid,cv2.RETR_EXTERNAL,cv2.CHAIN_APPROX_SIMPLE)
    def bands(mask):
        indexes=np.flatnonzero(mask)
        return int(1+np.sum(np.diff(indexes)>3)) if len(indexes) else 0
    result=[]
    for contour in contours:
        x,y,w,h=cv2.boundingRect(contour)
        if w<sample.width*.35 or h<sample.height*.09:continue
        rows=bands(np.count_nonzero(horizontal[y:y+h,x:x+w],axis=1)>w*.45)
        columns=bands(np.count_nonzero(vertical[y:y+h,x:x+w],axis=0)>h*.4)
        if rows>=5 and columns>=3:
            result.append({'filas':rows-1,'columnas':columns-1,'caja':[round(x/sample.width,4),round(y/sample.height,4),round(w/sample.width,4),round(h/sample.height,4)]})
    return sorted(result,key=lambda item:item['caja'][1])[:8]
