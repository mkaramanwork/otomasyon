import os, secrets
import numpy, scipy
from fastapi import FastAPI, HTTPException, Header, Depends
from pydantic import BaseModel
from engine import calculate, VERSION, REGISTRY
app=FastAPI(title='MK VMS Scientific Engine',version=VERSION,docs_url=None,redoc_url=None,openapi_url=None)
def auth(authorization: str = Header(default='')):
    token=os.environ.get('VMS_ENGINE_TOKEN','')
    if len(token)<32 or not secrets.compare_digest(authorization,'Bearer '+token): raise HTTPException(401,'Invalid engine token')
class Calculation(BaseModel):
    calculator:str
    input:dict
@app.get('/health',dependencies=[Depends(auth)])
def health(): return {'status':'ok','version':VERSION,'algorithms':sorted(REGISTRY)}
@app.post('/api/v1/calculate',dependencies=[Depends(auth)])
def calc(request:Calculation):
    try: result=calculate(request.calculator,request.input)
    except (ValueError,KeyError,TypeError,ArithmeticError,SyntaxError) as e: raise HTTPException(422,str(e))
    return {'calculator':request.calculator,'version':VERSION,'libraries':{'numpy':numpy.__version__,'scipy':scipy.__version__},'metrics':result,'validation_status':'preliminary','requires_technical_review':True}
