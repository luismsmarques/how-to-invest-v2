// Seconds in the finished video. Narration runs at 1.13x.
const K=1.13,O=[.1,7.45,19.9,27.65,35.97],END=40.9;
const L=[
[0,[0,'Duas'],[.44,'pessoas'],[.88,'receberam']],[0,[1.5,'os'],[1.72,'mesmos'],[2.2,'200 €']],[0,[3.0,'de'],[3.26,'dividendos.']],[0,[4.28,'Uma'],[4.52,'pagou'],[4.98,'56 €']],[0,[5.68,'de'],[6.0,'imposto.']],[0,[6.84,'A'],[6.98,'outra,'],[7.26,'86.']],
[1,[0,'Um'],[.28,'exemplo:']],[1,[1.14,'ações'],[1.44,'americanas,']],[1,[2.44,'numa'],[2.62,'plataforma'],[3.16,'lá'],[3.44,'fora.']],[1,[4.24,'Os'],[4.36,'Estados'],[4.68,'Unidos']],[1,[5.02,'ficam'],[5.38,'com'],[5.64,'15%:']],[1,[6.7,'30 €.']],[1,[8.32,'Portugal'],[8.58,'cobra'],[8.9,'28%,']],[1,[10.34,'mas'],[10.78,'desconta']],[1,[11.28,'o'],[11.38,'que'],[11.44,'já'],[11.64,'pagaste.']],[1,[12.48,'Faltam'],[12.92,'26 €.']],
[2,[0,'Mas,'],[.86,'sem'],[.98,'um'],[1.2,'certo'],[1.42,'formulário,']],[2,[2.4,'os'],[2.46,'Estados'],[2.78,'Unidos']],[2,[3.08,'ficam'],[3.36,'com'],[3.64,'30%:']],[2,[4.74,'60 €.']],[2,[6.32,'E'],[6.44,'Portugal'],[6.84,'continua']],[2,[7.22,'a'],[7.36,'descontar'],[7.86,'só'],[8.1,'30.']],
[3,[0,'O'],[.28,'formulário'],[.74,'chama-se']],[3,[1.44,'W-8BEN.']],[3,[3.38,'A'],[3.5,'plataforma'],[3.94,'costuma']],[3,[4.36,'pedi-lo'],[4.8,'quando']],[3,[5.08,'abres'],[5.4,'a'],[5.56,'conta,']],[3,[6.28,'e'],[6.4,'vale'],[6.56,'até'],[6.82,'ao'],[7.0,'fim']],[3,[7.1,'do'],[7.28,'terceiro'],[7.74,'ano']],[3,[8.02,'depois'],[8.5,'da'],[8.68,'assinatura.']],
[4,[0,'Vê'],[.3,'se'],[.46,'o'],[.62,'teu']],[4,[.8,'ainda'],[1.04,'está'],[1.28,'válido.']],[4,[2.14,'E'],[2.24,'guarda'],[2.56,'isto']],[4,[2.98,'para'],[3.3,'quando']],[4,[3.46,'chegar'],[3.72,'o'],[3.94,'IRS.']]];
const caps=L.map(([l,...w])=>w.map(([s,x])=>[O[l]+s/K,x]));caps.forEach((c,i)=>c.end=Math.min(caps[i+1]?caps[i+1][0][0]:END,c[c.length-1][0]+1.2));
const R='<span style="color:#FF8A7E">';
const T={caps,legal:37.86,
note:[[1.9,7.45,'Exemplo ilustrativo, explicado a seguir'],[7.45,19.9,'Exemplo ilustrativo: ações americanas, taxa de 28% em Portugal, sem englobamento'],[19.9,25.49,'Exemplo ilustrativo: a taxa americana sem o formulário é de 30%'],[25.49,28.3,'60 € nos Estados Unidos + 26 € em Portugal = 86 €'],[28.3,37.86,'A convenção com os Estados Unidos limita a taxa a 15%. Regras de dezembro de 2026']],
big:[[0,1.9,112,'200 €<br>'+R+'de dividendos</span>'],[1.9,3.85,100,'Os mesmos 200&nbsp;€<br>'+R+'Outro imposto</span>'],[3.85,6.15,120,'Uma pagou<br>'+R+'56 €</span>'],[6.15,7.45,120,'A outra<br>'+R+'86 €</span>'],[7.45,11.2,116,'Um exemplo:<br>'+R+'ações dos EUA</span>'],[11.2,14.81,116,'Estados Unidos<br>'+R+'15% = 30 €</span>'],[14.81,16.95,116,'Portugal<br>'+R+'28% = 56 €</span>'],[16.95,18.45,116,'Menos os 30 €<br>'+R+'já pagos</span>'],[18.45,19.9,130,'Total<br>'+R+'56 €</span>'],[19.9,22,112,'E sem o<br>'+R+'formulário?</span>'],[22,25.49,116,'Estados Unidos<br>'+R+'30% = 60 €</span>'],[25.49,26.55,108,'Portugal só<br>'+R+'desconta 30 €</span>'],[26.55,28.3,130,'Total<br>'+R+'86 €</span>'],[28.3,30.64,190,'W-8BEN'],[30.64,33.15,108,'Pede-se ao<br>'+R+'abrir a conta</span>'],[33.15,35.97,108,'Vale até ao fim<br>'+R+'do 3.º ano</span>'],[35.97,37.86,120,'O teu ainda<br>'+R+'está válido?</span>'],[37.86,40.9,120,'Guarda para<br>'+R+'o IRS</span>']],
z:[[0,1]],page:[],
tags:[[4.95,7.45,165,1100,'<i>Imposto</i>56 €'],[6.95,7.45,679,1100,'<i>Imposto</i>86 €','c'],
[13.05,19.9,655,672,'<i>EUA</i>30 €','g'],[19.0,19.9,776,835,'<i>Portugal</i>26 €','g'],
[23.7,28.3,738,745,'<i>EUA</i>60 €','g'],[27.0,28.3,720,1040,'<i>Portugal</i>26 €','g'],
[33.6,35.97,170,860,'<i>Assinado em 2026</i>Até 31/12/2029','c'],
[35.97,40.9,125,1100,'<i>Com o formulário</i>56 €'],[35.97,40.9,650,1100,'<i>Sem o formulário</i>86 €','c']]};
