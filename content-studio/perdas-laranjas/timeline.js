// Seconds in the finished video. Narration runs at 1.07x.
const K=1.07,O=[.1,4.85,10.55,18.95],END=28.5;
const L=[
[0,[0,'Perdeste'],[.38,'dinheiro']],[0,[.68,'numa'],[.96,'venda'],[1.28,'na'],[1.4,'bolsa?']],[0,[2.0,'Tens de'],[2.46,'a'],[2.6,'declarar']],[0,[3.06,'na'],[3.16,'mesma.']],[0,[3.75,'E'],[3.98,'ainda'],[4.26,'bem.']],
[1,[0,'Imagina:']],[1,[.95,'ganhaste'],[1.46,'1 000 €']],[1,[2.06,'numa'],[2.3,'venda,']],[1,[2.76,'e'],[3.05,'perdeste'],[3.5,'400 €']],[1,[4.32,'noutra,']],[1,[4.8,'no'],[5.05,'mesmo'],[5.3,'ano.']],
[2,[0,'Só'],[.28,'com'],[.46,'o'],[.58,'ganho,']],[2,[1.06,'eram'],[1.26,'280 €']],[2,[2.58,'de'],[2.76,'imposto.']],[2,[3.6,'Com'],[3.8,'a'],[3.9,'perda,']],[2,[4.4,'só'],[4.68,'contam'],[5.0,'600 €.']],[2,[6.0,'E'],[6.34,'o'],[6.44,'imposto']],[2,[6.86,'passa'],[7.16,'a'],[7.34,'168 €.']],
[3,[0,'E'],[.2,'se'],[.38,'o'],[.46,'ano']],[3,[.62,'acabar'],[.96,'no'],[1.18,'vermelho?']],[3,[2.1,'A'],[2.28,'perda'],[2.56,'pode'],[2.76,'passar']],[3,[3.1,'para'],[3.3,'os'],[3.45,'5 anos'],[4.0,'seguintes,']],[3,[4.8,'mas'],[5.05,'só'],[5.3,'com']],[3,[5.5,'englobamento.']],[3,[6.75,'Guarda'],[7.05,'isto,']],[3,[7.4,'para'],[7.65,'quando'],[7.9,'fores']],[3,[8.15,'entregar'],[8.5,'o'],[8.65,'IRS.']]];
const caps=L.map(([l,...w])=>w.map(([s,x])=>[O[l]+s/K,x]));caps.forEach((c,i)=>c.end=Math.min(caps[i+1]?caps[i+1][0][0]:END,c[c.length-1][0]+1.2));
const R='<span style="color:#FF8A7E">',H='<small style="margin:0 0 14px">';
const T={caps,legal:25.3,note:[6.2,18.9,'Exemplo: ações e ETF vendidos até 2 anos depois da compra, com imposto de 28%'],
big:[[0,1.95,124,'Perdeste<br>'+R+'na bolsa?</span>'],[1.95,3.65,124,'Declara<br>na mesma'],[6.2,7.65,190,H+'Ganho</small>1 000 €<small>1 laranja = 100 €</small>'],[7.75,10.5,190,H+'Perda</small>'+R+'−400 €</span>'],[14.65,16.2,190,H+'Só contam</small>600 €'],[18.95,20.85,124,'Ano no<br>'+R+'vermelho?</span>'],[21.9,23.4,230,'5 anos<small>para usar a perda</small>'],[23.4,25.25,108,'Só com<br>englobamento'],[25.3,28.5,124,'Guarda para<br>o teu IRS']],
tags:[[11.6,13.85,110,520,'<i>Imposto só com o ganho</i>280 €','c'],[16.2,18.95,130,520,'<i>Sem a perda</i>280 €','c'],[17.3,18.95,620,520,'<i>Com a perda</i>168 €']]};
