import json, math, unittest, pathlib, os
from engine import calculate, REGISTRY
CATALOG=json.loads((pathlib.Path(__file__).resolve().parents[2]/'config/vms_algorithms.json').read_text(encoding='utf-8'))
class EngineTests(unittest.TestCase):
    def test_all_examples(self):
        self.assertEqual(set(REGISTRY),{k for k,v in CATALOG.items() if v['status']=='preview'})
        for key in REGISTRY:
            with self.subTest(key=key): json.dumps(calculate(key,CATALOG[key]['example']),allow_nan=False)
    def test_repeatability(self):
        r=calculate('repeatability',{'values':[1,2,3]});self.assertEqual(r['mean'],2);self.assertEqual(r['sd'],1);self.assertEqual(r['rsd_percent'],50)
    def test_precision(self):
        r=calculate('intermediate_precision',{'groups':[[1,3],[3,5],[5,7]]});self.assertAlmostEqual(r['ms_within'],2);self.assertAlmostEqual(r['variance_between'],3);self.assertAlmostEqual(r['sd_intermediate'],math.sqrt(5))
    def test_grubbs(self):
        r=calculate('grubbs',{'values':[45.21,45.25,45.19,45.23,45.24,45.20,46.8]});self.assertAlmostEqual(r['critical'],2.019968,places=5);self.assertTrue(r['suspected']);self.assertEqual(r['excluded'],[])
    def test_gum(self):
        r=calculate('gum',{'standard_uncertainties':[3,4],'sensitivities':[1,1],'k':2});self.assertEqual(r['U'],10)
        r=calculate('gum',{'standard_uncertainties':[3,4],'sensitivities':[1,1],'k':2,'correlation':[[1,.5],[.5,1]]});self.assertAlmostEqual(r['uc'],math.sqrt(37))
    def test_recovery(self): self.assertAlmostEqual(calculate('recovery',{'original':[10],'spiked':[14.8],'added':[5]})['mean_recovery'],96)
    def test_gravimetric(self): self.assertEqual(calculate('gravimetric',{'m0':10,'m1':20,'m2':18})['loss_percent'],20)
    def test_qualitative(self): self.assertAlmostEqual(calculate('qualitative',{'tp':48,'tn':49,'fp':1,'fn':2})['accuracy'],.97)
    def test_formula(self): self.assertAlmostEqual(calculate('formula',{'expression':'(V-B)*C*M/m','variables':{'V':.0713,'B':0,'C':.1,'M':56.1056,'m':20}})['value'],.0200016464)
    def test_invalid(self):
        for k,d in [('formula',{'expression':'__import__("os")','variables':{}}),('repeatability',{'values':[1]}),('repeatability',{'values':[1,float('nan')]}),('gum',{'standard_uncertainties':[1,1],'sensitivities':[1,1],'k':2,'correlation':[[1,2],[2,1]]}),('intermediate_precision',{'groups':[[1,2],[1,2,3]]})]:
            with self.subTest(k=k), self.assertRaises(ValueError):calculate(k,d)
if __name__=='__main__': unittest.main()
