// Seconds in the finished video. Narration runs at 1.07x.
const K=1.07,O=[.1,5.4,11.95,18.5],END=26;
const L=[
[0,[0,'Tens'],[.3,'conta']],[0,[.62,'numa'],[.86,'corretora']],[0,[1.36,'lá'],[1.58,'fora?']],[0,[2.42,'Vai'],[2.54,'ao'],[2.74,'IRS,']],[0,[3.8,'mesmo'],[3.96,'que'],[4.12,'não']],[0,[4.34,'tenhas'],[4.56,'vendido'],[4.92,'nada.']],
[1,[0,'Pensa'],[.4,'num'],[.64,'mealheiro']],[1,[1.12,'em'],[1.3,'casa'],[1.52,'do'],[1.7,'vizinho.']],[1,[2.54,'Não'],[2.66,'lhe'],[2.8,'mexeste.']],[1,[3.68,'Mas'],[3.84,'é'],[4.04,'teu,']],[1,[4.24,'e'],[4.76,'as'],[4.92,'Finanças']],[1,[5.42,'querem'],[5.76,'saber']],[1,[6.06,'que'],[6.36,'existe.']],
[2,[0,'Vai'],[.32,'no'],[.44,'anexo'],[1.0,'J,']],[2,[1.64,'no'],[1.76,'quadro'],[2.14,'11.']],[2,[3.1,'Aí'],[3.36,'só']],[2,[3.78,'identificas'],[4.28,'a'],[4.4,'conta.']],[2,[5.18,'Não'],[5.3,'pagas'],[5.64,'imposto']],[2,[6.06,'por'],[6.28,'a'],[6.4,'teres.']],
[3,[0,'Se'],[.28,'vendeste,']],[3,[.94,'ou'],[1.3,'recebeste']],[3,[1.8,'dividendos,']],[3,[2.98,'isso'],[3.12,'declara-se']],[3,[3.72,'à'],[3.86,'parte.']],[3,[4.62,'Guarda'],[4.94,'isto,']],[3,[5.36,'para'],[5.72,'quando'],[5.9,'fores']],[3,[6.2,'entregar'],[6.54,'o'],[6.74,'IRS.']]];
const caps=L.map(([l,...w])=>w.map(([s,x])=>[O[l]+s/K,x]));caps.forEach((c,i)=>c.end=Math.min(caps[i+1]?caps[i+1][0][0]:END,c[c.length-1][0]+1.2));
const R='<span style="color:#FF8A7E">',H='<small style="margin:0 0 14px">';
const T={caps,legal:22.75,note:[0,0,''],
big:[[0,2.35,130,'Conta numa<br>corretora<br>'+R+'lá fora?</span>'],[2.35,5.35,130,'Vai ao IRS<small>mesmo sem vendas</small>'],[7.7,8.8,130,'Não mexeste<br>nele'],[8.8,11.9,130,'Mas '+R+'é teu</span>'],[13.2,14.8,140,'Quadro 11<small>do anexo J</small>'],[14.8,16.7,112,'Só identificas<br>a conta'],[16.75,18.45,130,'Não pagas<br>imposto<small>por a teres</small>'],[18.6,22.7,124,'Declara<br>à parte'],[22.75,26,124,'Guarda para<br>o teu IRS']],
tags:[[14.0,16.7,268,935,'Anexo J<br>Quadro 11','w',15],[18.8,22.7,90,500,'<i>Se tiveste</i>Vendas'],[19.9,22.7,480,500,'<i>Se tiveste</i>Dividendos','c']]};
