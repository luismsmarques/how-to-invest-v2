// Seconds in the finished video. Narration runs at 1.05x. The honey level is the real balance, year by year (fill.py).
const K=1.05,O=[.1,6.75,11.4,25.75],F0=14.8,F1=20.9;
const L=[ // caption lines: [line, [start, word]...]
[0,[0,'Same'],[.36,'money.']],[0,[1.24,'Same'],[1.36,'growth.']],[0,[2.38,'But'],[2.5,'one'],[2.82,'ends up']],[0,[3.24,'almost'],[3.62,'$17,000'],[5.12,'short.']],[0,[6.2,'Why?']],
[1,[0,'Because'],[.38,'of'],[.56,'a'],[.7,'hole']],[1,[1.02,'this'],[1.48,'small.']],[1,[2.6,'A'],[2.66,'fee'],[2.84,'of'],[3.04,'1.5%']],[1,[4.0,'a'],[4.22,'year.']],
[2,[0,"Here's"],[.28,'an'],[.38,'example.']],[2,[1.46,'$10,000,'],[2.04,'invested'],[2.98,'once,']],[2,[3.5,'for'],[3.96,'30'],[4.42,'years,']],[2,[4.96,'growing'],[5.28,'6%'],[5.92,'a year']],[2,[6.4,'before'],[6.8,'fees.']],[2,[7.92,'With'],[8.1,'a'],[8.22,'0.2%'],[9.32,'fee,']],[2,[9.98,'it'],[10.06,'ends'],[10.24,'at']],[2,[10.4,'about'],[10.64,'$54,000.']],[2,[12.24,'With'],[12.5,'1.5%,']],[2,[13.64,'about'],[13.9,'$37,000.']],
[3,[0,'Fees'],[.36,'compound'],[.76,'too.']],[3,[1.64,'Just'],[1.84,'like'],[2.06,'returns'],[2.42,'do.']],[3,[3.36,'So'],[3.58,'check'],[3.84,'the'],[4.08,'fee']],[3,[4.38,'before'],[4.96,'you']],[3,[5.16,'compare'],[5.48,'returns.']],[3,[6.36,'And'],[6.64,'save'],[6.9,'this']],[3,[7.26,'for'],[7.52,'when'],[7.68,'you'],[7.84,'do.']]];
const caps=L.map(([l,...w])=>w.map(([s,x])=>[O[l]+s/K,x]));caps.forEach((c,i)=>c.end=Math.min(caps[i+1]?caps[i+1][0][0]:34,c[c.length-1][0]+1.2));
const yr=t=>Math.round(30*Math.min(1,Math.max(0,(t-F0)/(F1-F0)))),R='<span style="color:#FF8A7E">';
const T={caps,legal:30.9,
big:[[0,2.35,124,'Same growth.<br>'+R+'$17,000 less?</span><small>An example over 30 years</small>'],[6,6.75,190,'Why?'],[9.6,11.4,280,'1.5%<small>a year in fees</small>'],[12.8,21.3,120,t=>'Year '+yr(t)],[27.3,28.95,112,'Fees compound<br>'+R+'too</span>'],[31.8,34,124,'Save this<br>for later']],
tags:[[3.3,6.75,470,440,'<i>In this example, almost</i>$17,000 less','c'],[12.85,14.8,150,440,'<i>Invested</i>$10,000'],[13,14.8,590,440,'<i>Invested</i>$10,000'],[14.8,21.4,190,440,'<i>Fee</i>0.2%'],[14.9,21.4,630,440,'<i>Fee</i>1.5%','c'],[21.4,23.05,150,440,'<i>Fee 0.2%</i>≈ $54,000'],[24.5,25.75,150,440,'<i>Fee 0.2%</i>≈ $54,000'],[24.6,25.75,580,440,'<i>Fee 1.5%</i>≈ $37,000','c']]};
