import re,sys
src=open(sys.argv[1]).read()
out=['<?php']
for fn in ['unitScales','normalizeUnit','convertUnit']:
    i=src.find('function '+fn+'(')
    # find matching closing brace
    j=src.find('{',i); d=0
    for k in range(j,len(src)):
        if src[k]=='{': d+=1
        elif src[k]=='}':
            d-=1
            if d==0: break
    out.append(src[i:k+1])
open(sys.argv[2],'w').write('\n'.join(out)+"\n")
