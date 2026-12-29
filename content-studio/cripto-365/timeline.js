// Seconds in the finished video. Narration runs at 1.1x.
const K=1.1,O=[.1,6.65,14.95,20.3,29.3],END=35.6;
const L=[
[0,[0,'A'],[.24,'mesma'],[.48,'venda']],[0,[.78,'de'],[1.02,'criptomoedas']],[0,[1.86,'pode'],[2.08,'pagar'],[2.46,'137 €']],[0,[4.04,'de'],[4.3,'imposto.']],[0,[5.16,'Ou'],[5.3,'zero.']],[0,[6.22,'Depende'],[6.38,'do'],[6.58,'calendário.']],
[1,[0,'Um'],[.3,'exemplo:']],[1,[1.34,'comprar'],[1.6,'por'],[1.86,'1 000 €,']],[1,[2.94,'vender'],[3.16,'por'],[3.48,'1 500 €,']],[1,[4.42,'e'],[4.6,'pagar'],[4.92,'10 €']],[1,[5.22,'de'],[5.48,'comissões.']],[1,[6.6,'O'],[6.72,'ganho'],[7.04,'são'],[7.4,'490 €.']],
[2,[0,'Ao'],[.28,'fim'],[.42,'de'],[.62,'10'],[.88,'meses,']],[2,[1.6,'o'],[1.74,'ganho'],[1.98,'paga'],[2.42,'28%.']],[2,[3.8,'São'],[4.36,'137 €.']],
[3,[0,'A'],[.28,'partir'],[.52,'dos'],[.84,'365'],[1.96,'dias,']],[3,[3.02,'em'],[3.12,'regra,'],[3.96,'zero.']],[3,[4.62,'Mas'],[5.0,'só'],[5.4,'se'],[5.58,'quem'],[5.76,'compra']],[3,[6.02,'for'],[6.28,'da'],[6.4,'União'],[6.68,'Europeia,']],[3,[7.36,'ou'],[7.72,'de'],[7.9,'um'],[8.02,'país']],[3,[8.24,'com'],[8.48,'acordo'],[8.76,'fiscal']],[3,[9.14,'com'],[9.34,'Portugal.']],
[4,[0,'E'],[.26,'atenção:']],[4,[1.14,'nos'],[1.28,'dois'],[1.6,'casos,']],[4,[2.08,'a'],[2.44,'venda'],[2.8,'declara-se.']],[4,[3.88,'Guarda'],[4.24,'isto,']],[4,[4.58,'para'],[4.88,'quando'],[5.02,'fores']],[4,[5.34,'entregar'],[5.6,'o'],[5.78,'IRS.']]];
const caps=L.map(([l,...w])=>w.map(([s,x])=>[O[l]+s/K,x]));caps.forEach((c,i)=>c.end=Math.min(caps[i+1]?caps[i+1][0][0]:END,c[c.length-1][0]+1.2));
const R='<span style="color:#FF8A7E">';
const COND='O zero depende de quem compra: residente na UE/EEE ou num país com acordo fiscal com Portugal';
const T={caps,legal:32.75,
note:[[2.3,4.9,'Exemplo ilustrativo: ganho de 490 €, sem outras vendas no ano'],[4.9,6.65,COND],[14.95,20.3,'Menos de 365 dias entre a compra e a venda. 28% de 490 € = 137,20 €'],[22.9,29.3,COND]],
big:[[0,2.3,108,'A mesma venda<br>'+R+'de cripto</span>'],[2.3,5.7,96,'Imposto a pagar'],[5.7,6.65,120,'Depende do<br>'+R+'calendário</span>'],[6.65,14.95,110,'O exemplo'],[14.95,16.45,150,'10 meses<br>'+R+'depois</span>'],[16.45,20.3,110,'Aos 10 meses'],[20.3,22.9,170,'365 dias<small>desde a compra</small>'],[22.9,24.45,110,'A linha dos<br>365 dias'],[24.45,29.3,98,'Zero, mas só<br>'+R+'se quem compra</span>'],[29.3,31.3,140,R+'Atenção</span>'],[31.3,32.75,110,'Nos dois casos'],[32.75,35.6,120,'Guarda para<br>o teu IRS']],
z:[[0,1],[10.7,1.14],[13.1,1],[18.35,1.14],[20.3,1],[26.95,1.1],[29.3,1]],
// from, to, top, size, class, html, fade out
page:[[2.35,4.15,690,46,'m','<small>ao fim de 10 meses</small>'],[2.35,4.15,780,132,'m','<b>137,20 €</b>',1],[4.92,5.7,690,46,'m','<small>ao fim de 14 meses</small>'],[4.92,5.7,760,230,'m','0 €'],
[7.9,14.95,670,54,'r','<span>Compra</span><span>1 000 €</span>'],[9.75,14.95,775,54,'r','<span>Venda</span><span>1 500 €</span>'],[11.05,14.95,880,54,'r','<span>Comissões</span><span>10 €</span>'],[13.1,14.95,985,62,'','<hr>'],[13.15,14.95,1025,72,'r','<b>Ganho</b><b>490 €</b>'],
[16.45,20.3,690,84,'m','490 € × 28%'],[18.8,20.3,850,128,'m','<b>137,20 €</b>'],[18.8,20.3,1010,46,'m','<small>de imposto</small>'],
[22.9,24.45,700,46,'m','<small>antes</small>'],[22.9,24.45,760,130,'m','<b>28%</b>'],[23.75,24.45,985,46,'m','<small>a partir daqui, em regra</small>'],[23.75,24.45,1045,150,'m','0 €'],
[24.45,29.3,680,46,'m','<small>for residente</small>'],[26.0,29.3,780,68,'m','na UE ou no EEE'],[26.95,29.3,900,46,'m','<small>ou</small>'],[27.55,29.3,980,60,'m','num país com'],[27.55,29.3,1050,60,'m','acordo fiscal'],
[31.3,32.75,690,58,'r','<span>10 meses</span><b>declara</b>'],[31.6,32.75,830,58,'r','<span>14 meses</span><b>declara</b>']],
tags:[]};
