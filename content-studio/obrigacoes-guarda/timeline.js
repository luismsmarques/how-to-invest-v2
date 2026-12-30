// Seconds in the finished video. Narration runs at 1.1x.
const K=1.1,O=[.1,6.15,16.85,23.8,28.5],END=36.1;
const L=[
[0,[0,'Uma'],[.28,'Obrigação']],[0,[.76,'do'],[.92,'Tesouro']],[0,[1.46,'pode'],[1.68,'render'],[2.06,'94 €…']],[0,[3.64,'e'],[4.26,'tu'],[4.46,'ficares']],[0,[4.78,'só'],[5.02,'com'],[5.26,'54.']],
[1,[0,'Um'],[.3,'exemplo:']],[1,[1.34,'gastas'],[1.84,'990 €']],[1,[3.2,'numa'],[3.44,'obrigação']],[1,[4.06,'que'],[4.36,'paga'],[4.74,'3%'],[5.5,'ao'],[5.68,'ano.']],[1,[6.56,'Passados'],[6.96,'4'],[7.32,'anos,']],[1,[8.06,'e'],[8.16,'já'],[8.36,'com'],[8.54,'o'],[8.62,'imposto'],[9.18,'pago,']],[1,[9.82,'ganhaste'],[10.22,'94 €.']],
[2,[0,'Mas'],[.26,'há'],[.5,'bancos']],[2,[.9,'e'],[1,'corretoras']],[2,[1.6,'que'],[1.96,'cobram'],[2.3,'só']],[2,[2.58,'para'],[2.78,'guardar'],[3.12,'o'],[3.26,'título.']],[2,[4.06,'A'],[4.2,'10 €'],[4.62,'por'],[4.8,'ano,']],[2,[5.08,'são'],[5.52,'40 €'],[6.36,'em'],[6.64,'4'],[6.88,'anos.']],
[3,[0,'Sobram'],[.58,'54.']],[3,[1.96,'Mais'],[2.26,'de'],[2.48,'40%']],[3,[3.26,'do'],[3.44,'ganho'],[3.88,'foi']],[3,[4.06,'para'],[4.26,'a'],[4.4,'comissão.']],
[4,[0,'Nem'],[.36,'todos'],[.68,'cobram.']],[4,[1.64,'Procura,'],[2.12,'na'],[2.44,'lista']],[4,[2.68,'de'],[2.98,'preços,']],[4,[3.58,'a'],[3.72,'comissão'],[4.18,'de']],[4,[4.38,'guarda'],[4.76,'de'],[4.88,'títulos.']],[4,[5.84,'E'],[6.04,'guarda'],[6.36,'isto,']],[4,[7.04,'para'],[7.12,'quando']],[4,[7.26,'fores'],[7.62,'comparar.']]];
const caps=L.map(([l,...w])=>w.map(([s,x])=>[O[l]+s/K,x]));caps.forEach((c,i)=>c.end=Math.min(caps[i+1]?caps[i+1][0][0]:END,c[c.length-1][0]+1.2));
const R='<span style="color:#FF8A7E">';
const T={caps,legal:33.75,
note:[[1.97,6.15,'Exemplo ilustrativo, explicado a seguir'],[7.3,15,'Exemplo ilustrativo: comprada a 98% do valor nominal, com 10 € de comissão de compra'],[15,16.85,'Valor arredondado: 93,88 € em 4 anos'],[20.3,23.8,'10 € por ano é um exemplo: o valor depende do banco ou da corretora'],[23.8,28.5,'93,88 € − 40 € = 53,88 €. Exemplo ilustrativo']],
big:[[0,3.35,104,'Ganhas 94 €<br>'+R+'e ficas com 54?</span>'],[3.35,4.85,112,'E os outros<br>'+R+'40 €?</span>'],[4.85,6.15,120,'Ficam 54 €'],[6.15,12.05,104,'Obrigação<br>do Tesouro'],[12.05,15,140,'4 anos<br>'+R+'depois</span>'],[15,16.85,120,'Ganhaste 94 €<small>já com o imposto pago</small>'],[16.85,20.3,108,'A comissão<br>'+R+'de guarda</span>'],[20.3,22.55,120,'10 € por ano'],[22.55,23.8,170,R+'−40 €</span><small>em 4 anos</small>'],[23.8,25.55,130,'Sobram 54 €'],[25.55,28.5,120,R+'Mais de 40%</span><small>do ganho foi para a comissão</small>'],[28.5,29.95,96,'Nem todos cobram'],[29.95,33.75,104,'Procura isto<br>na lista de preços'],[33.75,36.1,116,'Guarda para<br>comparares']],
z:[[0,1]],
// from, to, top, size, class, html, fade out
page:[[20.99,23.8,492,66,'r','<span>Ano 1</span><b>−10 €</b>'],[21.49,23.8,618,66,'r','<span>Ano 2</span><b>−10 €</b>'],[21.99,23.8,749,66,'r','<span>Ano 3</span><b>−10 €</b>'],[22.49,23.8,880,66,'r','<span>Ano 4</span><b>−10 €</b>'],
[25.55,28.5,640,46,'m','<small>comissão de guarda</small>'],[25.55,28.5,705,170,'m','<b>40 €</b>']],
// from, to, left, top, html, class
tags:[[1.97,3.35,395,820,'<i>Ganho em 4 anos</i>94 €'],[4.85,6.15,420,1060,'<i>Fica</i>54 €','c'],[7.75,12.05,330,600,'<i>Gastas</i>990 €'],[10.4,12.05,330,880,'<i>Recebes de juros</i>3% ao ano','c'],[15.35,16.85,400,820,'<i>Ganho</i>94 €'],[24.25,28.5,420,1060,'<i>Fica</i>54 €'],[31.8,33.75,250,800,'<i>Procura por</i>Comissão de<br>guarda de títulos<i style="margin:14px 0 0">ou «custódia»</i>','c']]};
