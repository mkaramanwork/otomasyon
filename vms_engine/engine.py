"""VMS scientific engine: preliminary algorithms, not accredited/validated software."""
import ast, math, operator
import numpy as np
from scipy import stats
VERSION='1.6.2'

def num(v):
    if isinstance(v,bool) or not isinstance(v,(int,float)) or not math.isfinite(v): raise ValueError('Sonlu sayi gerekli')
    return float(v)
def arr(v,n=2):
    if not isinstance(v,list) or not n<=len(v)<=10000: raise ValueError(f'Veri adedi {n}..10000 olmali')
    return np.array([num(x) for x in v],dtype=float)
def positive(v):
    v=num(v)
    if v<=0: raise ValueError('Pozitif deger gerekli')
    return v
def nonnegative(v):
    v=num(v)
    if v<0: raise ValueError('Negatif deger olamaz')
    return v
def alpha(d):
    a=num(d.get('alpha',.05))
    if not 0<a<1: raise ValueError('0 < alpha < 1')
    return a
def div(a,b):
    return a/b if b!=0 else None
def summary(x,a=.05):
    n=len(x); m=float(np.mean(x)); s=float(np.std(x,ddof=1)); se=s/math.sqrt(n); t=stats.t.ppf(1-a/2,n-1)
    return dict(n=n,mean=m,sd=s,variance=s*s,rsd_percent=div(100*s,abs(m)),median=float(np.median(x)),minimum=float(min(x)),maximum=float(max(x)),range=float(np.ptp(x)),standard_error=se,df=n-1,ci_low=m-t*se,ci_high=m+t*se,repeatability_limit_estimate=2.8*s,q1=float(np.quantile(x,.25)),q3=float(np.quantile(x,.75)),mad=float(np.median(abs(x-np.median(x)))))
def descriptive(d): return summary(arr(d['values']),alpha(d))
def groups(d):
    g=d['groups']
    if not isinstance(g,list) or not 2<=len(g)<=100: raise ValueError('2..100 grup gerekli')
    return [arr(x) for x in g]
def precision(d):
    g=groups(d); m=len(g[0]); k=len(g)
    if any(len(x)!=m for x in g): raise ValueError('Dengeli tek faktor tasarimi gerekli')
    allx=np.concatenate(g); mean=float(allx.mean()); sw=sum(float(np.sum((x-x.mean())**2)) for x in g); sb=m*sum(float((x.mean()-mean)**2) for x in g); dw=k*(m-1); db=k-1; mw=sw/dw; mb=sb/db; between=max(0,(mb-mw)/m); ip=math.sqrt(mw+between)
    f=div(mb,mw)
    return dict(mean=mean,n=len(allx),ss_between=sb,ss_within=sw,df_between=db,df_within=dw,ms_between=mb,ms_within=mw,f=f,p_value=float(stats.f.sf(f,db,dw)) if f is not None else None,sd_repeatability=math.sqrt(mw),variance_between=between,sd_intermediate=ip,rsd_ip_percent=div(100*ip,abs(mean)))
def bias(d):
    x=arr(d['values']); r=num(d['reference']); u=nonnegative(d.get('u_reference',0)); s=summary(x,alpha(d)); b=s['mean']-r; ub=math.hypot(s['standard_error'],u)
    return dict(**s,bias=b,bias_percent=div(100*b,r),u_bias=ub,bias_ratio=div(abs(b),ub))
def recovery(d):
    a=arr(d['original'],1); b=arr(d['spiked'],1); c=arr(d['added'],1)
    if len(a)!=len(b) or len(a)!=len(c) or np.any(c<=0): raise ValueError('Eslesmis veri ve pozitif katki gerekli')
    y=100*(b-a)/c
    return dict(recoveries=y.tolist(),mean_recovery=float(y.mean()),sd=float(y.std(ddof=1)) if len(y)>1 else None,n=len(y))
def linearity(d):
    x=arr(d['x'],3); y=arr(d['y'],3)
    if len(x)!=len(y) or np.ptp(x)==0 or np.ptp(y)==0: raise ValueError('Esit uzunlukta degisken x ve y gerekli')
    r=stats.linregress(x,y); fit=r.intercept+r.slope*x; resid=y-fit; sse=float(np.sum(resid**2)); unique=np.unique(x); pure=sum(float(np.sum((y[x==a]-y[x==a].mean())**2)) for a in unique); dfpe=len(x)-len(unique); dflof=len(unique)-2; lof=max(0,sse-pure); f=lof/dflof/(pure/dfpe) if dfpe>0 and dflof>0 and pure>0 else None
    return dict(n=len(x),slope=r.slope,intercept=r.intercept,r_squared=r.rvalue**2,p_slope=r.pvalue,slope_se=r.stderr,intercept_se=r.intercept_stderr,syx=math.sqrt(sse/(len(x)-2)),residuals=resid.tolist(),fitted=fit.tolist(),lack_of_fit_f=f,lack_of_fit_p=float(stats.f.sf(f,dflof,dfpe)) if f is not None else None,df_pure_error=dfpe,df_lack_of_fit=dflof,x_min=float(x.min()),x_max=float(x.max()))
def lod(d):
    s=float(arr(d['values']).std(ddof=1)); slope=positive(d.get('slope',1)); factor=positive(d.get('dilution',1)); l=positive(d.get('lod_multiplier',3)); q=positive(d.get('loq_multiplier',10))
    if q<l or s==0: raise ValueError('LOQ katsayisi LOD altinda olamaz; pozitif sapma gerekli')
    return dict(sd=s,lod=l*s/slope*factor,loq=q*s/slope*factor,experimental_confirmation_required=True)
def gum(d):
    u=arr(d['standard_uncertainties'],1); c=arr(d['sensitivities'],1); k=positive(d['k'])
    if len(u)>100 or len(u)!=len(c) or np.any(u<0): raise ValueError('Bilesen boyutlari veya belirsizlik hatali')
    R=np.eye(len(u)) if 'correlation' not in d else np.array([arr(row,1) for row in d['correlation']])
    if R.shape!=(len(u),len(u)) or not np.allclose(R,R.T) or not np.allclose(np.diag(R),1) or np.any(abs(R)>1) or np.min(np.linalg.eigvalsh(R))<-1e-10: raise ValueError('Gecerli korelasyon matrisi gerekli')
    a=u*c; variance=float(a@R@a); uc=math.sqrt(max(0,variance)); return dict(uc=uc,U=k*uc,k=k,component_variances=(a*a).tolist(),covariance_contribution=variance-float(a@a))
def nordtest(d):
    rw=nonnegative(d['u_rw']); ub=nonnegative(d['u_bias']); k=positive(d['k']); uc=math.hypot(rw,ub); return dict(uc=uc,U=k*uc,k=k)
def gravimetric(d):
    m0=num(d['m0']); m1=num(d['m1']); m2=num(d['m2']);
    if m1<=m0: raise ValueError('Numune kutlesi pozitif olmali')
    return dict(sample_mass=m1-m0,loss_percent=100*(m1-m2)/(m1-m0),residue_percent=100*(m2-m0)/(m1-m0))
def suspended(d): return dict(mg_per_l=1000*(num(d['m2_mg'])-num(d['m0_mg'])-num(d.get('blank_mg',0)))/positive(d['volume_ml']))
def qualitative(d):
    counts=[nonnegative(d[x]) for x in ['tp','tn','fp','fn']]; tp,tn,fp,fn=counts
    if any(x!=int(x) for x in counts) or sum(counts)==0: raise ValueError('Tam sayi sayim gerekli')
    n=sum(counts); po=(tp+tn)/n; pe=((tp+fp)*(tp+fn)+(tn+fn)*(tn+fp))/n**2
    return dict(n=n,sensitivity=div(tp,tp+fn),specificity=div(tn,tn+fp),accuracy=po,false_positive_rate=div(fp,fp+tn),false_negative_rate=div(fn,fn+tp),kappa=div(po-pe,1-pe))
def grubbs(d):
    x=arr(d['values'],3); a=alpha(d); n=len(x); s=float(x.std(ddof=1));
    if s==0: raise ValueError('Sifir varyans')
    i=int(np.argmax(abs(x-x.mean()))); g=float(abs(x[i]-x.mean())/s); t=stats.t.ppf(1-a/(2*n),n-2); crit=(n-1)/math.sqrt(n)*math.sqrt(t*t/(n-2+t*t)); den=(n-1)**2-n*g*g; p=min(1,2*n*stats.t.sf(math.sqrt(n*(n-2)*g*g/den),n-2)) if den>0 else 0
    return dict(n=n,G=g,critical=float(crit),p_value=float(p),suspect_index=i+1,suspect_value=float(x[i]),suspected=bool(g>crit),excluded=[])
def cochran(d):
    g=groups(d); m=len(g[0]); k=len(g); a=alpha(d)
    if any(len(x)!=m for x in g): raise ValueError('Cochran icin esit tekrar adedi gerekli')
    v=np.array([x.var(ddof=1) for x in g]); total=float(v.sum());
    if total==0: raise ValueError('Tum varyanslar sifir')
    i=int(np.argmax(v)); C=float(v[i]/total); f=stats.f.ppf(1-a/k,m-1,(k-1)*(m-1)); crit=float(f/(f+k-1))
    return dict(C=C,critical=crit,suspect_group=i+1,suspected=C>crit,variances=v.tolist(),excluded=[])
def normal(d,kind):
    x=arr(d['values'],8 if kind=='dagostino' else 3)
    if np.ptp(x)==0: raise ValueError('Sifir varyans')
    if kind=='shapiro' and len(x)>5000: raise ValueError('Shapiro p degeri icin n<=5000')
    r={'shapiro':stats.shapiro,'dagostino':stats.normaltest,'jarque_bera':stats.jarque_bera}[kind](x)
    return dict(statistic=r.statistic,p_value=r.pvalue,reject_h0=bool(r.pvalue<alpha(d)))
def test(d,kind):
    x=arr(d['x']); y=arr(d['y']) if kind!='t_one' else None
    if kind in ('t_paired','wilcoxon','pearson','spearman','kendall') and len(x)!=len(y): raise ValueError('Eslesmis veri gerekli')
    if kind=='t_one': r=stats.ttest_1samp(x,num(d['reference']))
    else: r={'t_ind':lambda a,b:stats.ttest_ind(a,b,equal_var=True),'t_welch':lambda a,b:stats.ttest_ind(a,b,equal_var=False),'t_paired':stats.ttest_rel,'mann_whitney':stats.mannwhitneyu,'wilcoxon':stats.wilcoxon,'pearson':stats.pearsonr,'spearman':stats.spearmanr,'kendall':stats.kendalltau,'levene':stats.levene,'bartlett':stats.bartlett}[kind](x,y)
    return dict(statistic=r.statistic,p_value=r.pvalue,reject_h0=bool(r.pvalue<alpha(d)))
def group_test(d,kind):
    g=groups(d); r={'anova':stats.f_oneway,'kruskal':stats.kruskal,'friedman':stats.friedmanchisquare}[kind](*g); return dict(statistic=r.statistic,p_value=r.pvalue,reject_h0=bool(r.pvalue<alpha(d)))
def bland(d):
    x=arr(d['x']); y=arr(d['y']);
    if len(x)!=len(y): raise ValueError('Eslesmis veri gerekli')
    z=x-y; m=float(z.mean()); s=float(z.std(ddof=1)); return dict(mean_difference=m,sd_difference=s,loa_low=m-1.96*s,loa_high=m+1.96*s,means=((x+y)/2).tolist(),differences=z.tolist())
def pt(d):
    x=num(d['result']); r=num(d['assigned']); s=positive(d['sigma_pt']); return dict(z=(x-r)/s)
def formula(d):
    expr=d['expression']; variables=d['variables']
    if not isinstance(expr,str) or len(expr)>500 or not isinstance(variables,dict) or len(variables)>50: raise ValueError('Formul siniri')
    vals={k:num(v) for k,v in variables.items() if isinstance(k,str) and k.isidentifier() and not k.startswith('_')}
    if len(vals)!=len(variables): raise ValueError('Gecersiz sembol')
    tree=ast.parse(expr,mode='eval');
    if len(list(ast.walk(tree)))>100: raise ValueError('Formul cok karmasik')
    ops={ast.Add:operator.add,ast.Sub:operator.sub,ast.Mult:operator.mul,ast.Div:operator.truediv,ast.Pow:operator.pow}
    funcs={'sqrt':math.sqrt,'log':math.log,'log10':math.log10,'exp':math.exp,'abs':abs}
    def run(n):
        if isinstance(n,ast.Constant): return num(n.value)
        if isinstance(n,ast.Name) and n.id in vals: return vals[n.id]
        if isinstance(n,ast.UnaryOp) and type(n.op) in (ast.UAdd,ast.USub): return num(run(n.operand)*(1 if isinstance(n.op,ast.UAdd) else -1))
        if isinstance(n,ast.BinOp) and type(n.op) in ops:
            a,b=run(n.left),run(n.right)
            if isinstance(n.op,ast.Pow) and abs(b)>20: raise ValueError('Us siniri')
            return num(ops[type(n.op)](a,b))
        if isinstance(n,ast.Call) and isinstance(n.func,ast.Name) and n.func.id in funcs and len(n.args)==1 and not n.keywords: return num(funcs[n.func.id](run(n.args[0])))
        raise ValueError('Izin verilmeyen ifade')
    return dict(value=run(tree.body))
REGISTRY={'descriptive':descriptive,'repeatability':descriptive,'intermediate_precision':precision,'bias':bias,'recovery':recovery,'linearity':linearity,'lod_loq':lod,'gum':gum,'nordtest':nordtest,'gravimetric':gravimetric,'suspended_solids':suspended,'qualitative':qualitative,'grubbs':grubbs,'cochran':cochran,'bland_altman':bland,'pt_z':pt,'formula':formula}
for key in ['shapiro','dagostino','jarque_bera']: REGISTRY[key]=lambda d,k=key:normal(d,k)
for key in ['t_one','t_ind','t_welch','t_paired','mann_whitney','wilcoxon','pearson','spearman','kendall','levene','bartlett']: REGISTRY[key]=lambda d,k=key:test(d,k)
for key in ['anova','kruskal','friedman']: REGISTRY[key]=lambda d,k=key:group_test(d,k)
def esd(d):
    x=arr(d['values'],4); a=alpha(d); r=num(d['max_outliers']); n=len(x)
    if r!=int(r) or not 1<=r<=min(n-3,100): raise ValueError('Aykiri aday sayisi 1..min(n-3,100)')
    current=x.copy(); idx=np.arange(n); steps=[]; accepted=0
    for step in range(int(r)):
        m=len(current); sd=float(current.std(ddof=1))
        if sd==0: break
        j=int(np.argmax(abs(current-current.mean()))); R=float(abs(current[j]-current.mean())/sd); t=stats.t.ppf(1-a/(2*m),m-2); lam=float((m-1)*t/math.sqrt(m*(m-2+t*t)))
        steps.append(dict(step=step+1,R=R,critical=lam,index=int(idx[j])+1,value=float(current[j])))
        if R>lam: accepted=step+1
        current=np.delete(current,j);idx=np.delete(idx,j)
    return dict(suspected_count=accepted,suspected_indices=[x['index'] for x in steps[:accepted]],steps=steps,excluded=[])
def selectivity(d):
    base=arr(d['control']); challenged=arr(d['interference']);
    if len(base)!=len(challenged): raise ValueError('Eslesmis veri gerekli')
    dif=challenged-base; r=summary(dif,alpha(d)); r['mean_difference']=r['mean']; r['relative_effect_percent']=div(100*r['mean'],float(base.mean())); return r
def working_range(d):
    levels=d['levels'];
    if not isinstance(levels,list) or not 2<=len(levels)<=100: raise ValueError('2..100 seviye gerekli')
    rows=[]
    for level in levels:
        r=bias(dict(values=level['values'],reference=level['reference'],u_reference=level.get('u_reference',0))); rows.append(dict(reference=num(level['reference']),mean=r['mean'],sd=r['sd'],rsd_percent=r['rsd_percent'],bias=r['bias'],bias_percent=r['bias_percent']))
    return dict(levels=rows,minimum_level=min(x['reference'] for x in rows),maximum_level=max(x['reference'] for x in rows),requires_levelwise_acceptance=True)
def horwitz(d):
    c=positive(d['mass_fraction']); rsd=nonnegative(d['observed_rsd_percent']);
    if c>1: raise ValueError('Kutle kesri 0..1')
    predicted=2**(1-.5*math.log10(c));return dict(predicted_rsd_percent=predicted,hor_rat=rsd/predicted)
def carryover(d):
    h=arr(d['high'],1); l=arr(d['low_before'],1); after=arr(d['low_after'],1)
    if len(h)!=len(l) or len(h)!=len(after) or np.any(h<=l): raise ValueError('Eslesmis veri; yuksek dusukten buyuk olmali')
    effects=100*(after-l)/(h-l);return dict(carryover_percent=effects.tolist(),mean_carryover_percent=float(effects.mean()))
def uncertainty_budget(d):
    components=d['components']; k=positive(d['k']);
    if not isinstance(components,list) or not 1<=len(components)<=100: raise ValueError('1..100 bilesen gerekli')
    u=[]; c=[]; dfs=[]; rows=[]
    for x in components:
        kind=x['distribution']; val=nonnegative(x['value']); sens=num(x.get('sensitivity',1)); df=x.get('df');
        if kind=='expanded': standard=val/positive(x['coverage_factor'])
        elif kind=='rectangular': standard=val/math.sqrt(3)
        elif kind=='triangular': standard=val/math.sqrt(6)
        elif kind=='resolution': standard=val/math.sqrt(12)
        elif kind=='type_a_mean':
            n=num(x['n']);
            if n!=int(n) or n<2: raise ValueError('Tip A n>=2')
            standard=val/math.sqrt(n);df=n-1
        elif kind=='standard':standard=val
        else:raise ValueError('Dagilim tanimsiz')
        if df is not None:df=positive(df)
        u.append(standard);c.append(sens);dfs.append(df);rows.append(dict(name=str(x.get('name',''))[:100],standard_uncertainty=standard,sensitivity=sens,df=df))
    r=gum(dict(standard_uncertainties=u,sensitivities=c,k=k,**({'correlation':d['correlation']} if 'correlation' in d else {})))
    variance=r['uc']**2; contributions=r['component_variances']; denom=sum(v*v/df for v,df in zip(contributions,dfs) if df is not None)
    df_eff=variance**2/denom if denom>0 and 'correlation' not in d else None
    r.update(components=rows,df_effective=df_eff,coverage_factor_t95=float(stats.t.ppf(.975,df_eff)) if df_eff else None);return r
def proficiency(d):
    delta=num(d['result'])-num(d['assigned']); u=nonnegative(d['u_result']); ref=nonnegative(d['u_assigned']); denominator=positive(math.hypot(u,ref)); return dict(score=delta/denominator)
REGISTRY.update({'generalized_esd':esd,'selectivity':selectivity,'robustness_pair':selectivity,'working_range':working_range,'horwitz':horwitz,'carryover':carryover,'uncertainty_budget':uncertainty_budget,'pt_zeta':proficiency,'pt_en':proficiency})
def clean(v):
    if isinstance(v,dict): return {k:clean(x) for k,x in v.items()}
    if isinstance(v,(list,tuple)): return [clean(x) for x in v]
    if isinstance(v,np.generic): return clean(v.item())
    if isinstance(v,float) and not math.isfinite(v): raise ValueError('Sonlu olmayan hesaplama; veri veya varsayimlari kontrol edin')
    return v
def pooled_sd(d):
    g=[np.asarray(x,dtype=float) for x in d['groups']]
    if len(g)<2 or any(len(x)<2 or not np.isfinite(x).all() for x in g): raise ValueError('Two groups with finite repeats required')
    df=sum(len(x)-1 for x in g); v=sum((len(x)-1)*float(np.var(x,ddof=1)) for x in g)/df
    return {'pooled_sd':v**0.5,'pooled_variance':v,'df':df,'groups_count':len(g),'repeatability_limit_estimate':2.8*math.sqrt(v)}
def f_variance(d):
    g=[np.asarray(x,dtype=float) for x in d['groups']]
    if len(g)!=2 or any(len(x)<2 or not np.isfinite(x).all() for x in g): raise ValueError('Two groups required')
    a,b=[float(np.var(x,ddof=1)) for x in g]; df1,df2=[len(x)-1 for x in g]
    if a<b: a,b,df1,df2=b,a,df2,df1
    if b<=0: raise ValueError('Positive variances required')
    f=a/b; alpha=float(d.get('alpha',.05))
    if not 0<alpha<1: raise ValueError('Invalid alpha')
    p=min(1.,2*min(float(stats.f.sf(f,df1,df2)),float(stats.f.cdf(f,df1,df2))))
    return {'statistic':f,'p_value':p,'critical':float(stats.f.isf(alpha/2,df1,df2)),'df1':df1,'df2':df2,'reject_h0':p<alpha}
REGISTRY.update({'pooled_sd':pooled_sd,'f_variance':f_variance})
def intermediate_crossed(d):
    g=d['groups']
    if not isinstance(g,list) or not 2<=len(g)<=100: raise ValueError('At least two analysts')
    a=len(g); b=len(g[0]); n=len(g[0][0])
    if not 2<=b<=100 or n<1 or a*b*n>100000: raise ValueError('Balanced replicated design required')
    if any(len(p)!=b or any(len(c)!=n for c in p) for p in g): raise ValueError('Balanced replicated design required')
    x=np.array([[arr(c,1) for c in p] for p in g]); grand=float(x.mean()); means=x.mean(axis=2); pm=means.mean(axis=1); dm=means.mean(axis=0)
    dfa,dfb=a-1,b-1; dfi=dfa*dfb; dfe=a*b*(n-1)
    msa=float(b*n*np.sum((pm-grand)**2)/dfa); msb=float(a*n*np.sum((dm-grand)**2)/dfb); msi=float(n*np.sum((means-pm[:,None]-dm[None,:]+grand)**2)/dfi)
    if n==1:
        raw={'person':(msa-msi)/b,'day':(msb-msi)/a}; v={k:max(0,z) for k,z in raw.items()}; ip=math.sqrt(msi+sum(v.values()))
        return dict(mean=grand,n=a*b,sd_repeatability=None,sd_intermediate=ip,rsd_ip_percent=div(100*ip,abs(grand)),variance_person=v['person'],variance_day=v['day'],variance_interaction=None,variance_residual_combined=msi,ms_person=msa,ms_day=msb,ms_interaction=None,ms_within=None,df_person=dfa,df_day=dfb,df_interaction=None,df_within=0,df_residual_combined=dfi,f_person=div(msa,msi),f_day=div(msb,msi),p_person=float(stats.f.sf(msa/msi,dfa,dfi)) if msi>0 else None,p_day=float(stats.f.sf(msb/msi,dfb,dfi)) if msi>0 else None,raw_variance_components=raw,negative_components=[k for k,z in raw.items() if z<0],unreplicated=True)
    mse=float(np.sum((x-means[:,:,None])**2)/dfe)
    raw={'person':(msa-msi)/(b*n),'day':(msb-msi)/(a*n),'interaction':(msi-mse)/n}; v={k:max(0,z) for k,z in raw.items()}; ip=math.sqrt(mse+sum(v.values()))
    return dict(mean=grand,n=a*b*n,sd_repeatability=math.sqrt(mse),sd_intermediate=ip,rsd_ip_percent=div(100*ip,abs(grand)),variance_person=v['person'],variance_day=v['day'],variance_interaction=v['interaction'],ms_person=msa,ms_day=msb,ms_interaction=msi,ms_within=mse,df_person=dfa,df_day=dfb,df_interaction=dfi,df_within=dfe,raw_variance_components=raw,negative_components=[k for k,z in raw.items() if z<0])
REGISTRY['intermediate_crossed']=intermediate_crossed
def calibration_curve(d):
    m=linearity(d); x=arr(d['x'],3); signal=arr(d['sample_signals'],1); slope=m['slope']
    if slope==0: raise ValueError('Zero calibration slope')
    x0=float((signal.mean()-m['intercept'])/slope); n=len(x); p=len(signal)
    m.update(calibration_x=x.tolist(),calibration_y=arr(d['y'],3).tolist(),sample_value=x0,u_calibration=float(m['syx']/abs(slope)*math.sqrt(1/p+1/n+(x0-float(x.mean()))**2/float(np.sum((x-x.mean())**2)))),df_calibration=n-2,sample_n=p,outside_range=bool(x0<x.min() or x0>x.max()))
    return m
REGISTRY['calibration_curve']=calibration_curve

def calculate(key,d):
    if key not in REGISTRY: raise ValueError('Algoritma aktif degil')
    if not isinstance(d,dict): raise ValueError('JSON nesnesi gerekli')
    return clean(REGISTRY[key](d))
