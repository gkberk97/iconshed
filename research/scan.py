import os,re,json,sys,collections as C
base=sys.argv[1]
P='heroicon|lucide|tabler|phosphor|fas|far|fab|bi|ri|mdi|gmdi|iconoir|simpleicon|fluentui|carbon|feathericon|bx|bxs|bxl|ionicon|codicon|hugeicons|flowbite'
RX=dict(
 bi_comp=r'<x-(?:'+P+r')-[a-z0-9-]+\b',
 bi_svg=r'@svg\(\s*[\'"][^\'"$]+[\'"]|\bsvg\(\s*[\'"][^\'"$]+[\'"]',
 bi_lit=r'[\'"](?:'+P+r')-(?:[osmc]-)?[a-z0-9-]+[\'"]',
 enum=r'\bHeroicon::[A-Z][A-Za-z0-9]+',
 alias=r'FilamentIcon::resolve\(',
 own=r'@icon\(\s*[\'"][^\'"$]+[\'"]|<x-icons?[.:][a-z0-9.-]+|<x-[a-z0-9-]*icon[a-z0-9.-]*\b[^>]*?\s(?:name|icon)="[a-z0-9_:-]+"',
 dyn=r'@?(?:svg|icon)\(\s*\$|<x-dynamic-component\b[^>]*icon|<x-[a-z0-9.:-]*icon[a-z0-9.-]*\b[^>]*?\s:(?:name|icon)=|<x-[a-z0-9.:-]*icon[a-z0-9.-]*\b[^>]*?\s(?:name|icon)="[^"]*\{\{|->(?:icon|navigationIcon|prefixIcon|suffixIcon|activeIcon)\(\s*(?:\$|fn\b|function\b|static\b)|\s:icon="\$|<x-filament::icon\b[^>]*\s:icon=',
 font=r'class="[^"]*\b(?:fa[srbld]?|fa-solid|fa-regular|fa-brands|bi|mdi|las|lab|bx|bxs|material-icons(?:-[a-z]+)?|material-symbols-[a-z]+)\s[^"]*"|class="[^"]*\b(?:ri|fa|bi|mdi)-[a-z0-9-]+[^"]*"',
 inline=r'<svg\b',
)
RX={k:re.compile(v) for k,v in RX.items()}
NM=('bi_comp','bi_svg','bi_lit','own','enum')
rows=[]
for repo in sorted(os.listdir(base)):
  p=os.path.join(base,repo)
  if not os.path.isdir(p):continue
  c=C.Counter();names=set();deps=[]
  try:
    d=json.load(open(os.path.join(p,'composer.json')));deps=[n for k in('require','require-dev') for n in d.get(k,{})]
  except Exception: pass
  for root,ds,fs in os.walk(p):
    ds[:]=[x for x in ds if x not in('vendor','node_modules','.git','tests','storage')]
    for fn in fs:
      if not fn.endswith('.php'):continue
      try:s=open(os.path.join(root,fn),errors='ignore').read()
      except Exception:continue
      bl=fn.endswith('.blade.php');c['blade']+=bl;c['php']+=not bl
      for k,rx in RX.items():
        if not bl and k not in('bi_lit','dyn','enum','alias','bi_svg'):continue
        m=rx.findall(s);c[k]+=len(m)
        if k in NM: names.update(x.strip('\'"') for x in m)
  rows.append(dict(repo=repo,deps=deps,c=dict(c),uniq=len(names)))
json.dump(rows,open(sys.argv[2],'w'))
print(len(rows))
