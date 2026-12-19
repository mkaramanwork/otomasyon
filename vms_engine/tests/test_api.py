import os, unittest
from unittest.mock import patch
from fastapi.testclient import TestClient
from main import app
class ApiTests(unittest.TestCase):
    def test_api(self):
        token='test-token-not-for-production-1234567890';h={'Authorization':'Bearer '+token}
        with patch.dict(os.environ,{'VMS_ENGINE_TOKEN':token}):
            c=TestClient(app)
            self.assertEqual(c.get('/health').status_code,401)
            self.assertEqual(c.get('/health',headers=h).status_code,200)
            r=c.post('/api/v1/calculate',headers=h,json={'calculator':'repeatability','input':{'values':[1,2,3]}})
            self.assertEqual(r.status_code,200);self.assertEqual(r.json()['metrics']['sd'],1)
            self.assertEqual(c.post('/api/v1/calculate',headers=h,json={'calculator':'formula','input':{'expression':'__import__("os")','variables':{}}}).status_code,422)
if __name__=='__main__':unittest.main()
