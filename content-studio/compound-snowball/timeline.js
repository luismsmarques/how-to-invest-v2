// Seconds in the finished video. Narration runs at 1.05x. Example: $10,000 once, 6% a year. Ball volume = balance (bolas.py).
const K=1.05,O=[.1,5.15,15.65,22.2];
const L=[
[0,[0,'This'],[.3,'snowball']],[0,[.84,'grew'],[1.18,'more']],[0,[1.54,'in'],[1.74,'its'],[1.9,'last'],[2.2,'10'],[2.5,'years']],[0,[2.8,'than'],[3.14,'in'],[3.28,'its']],[0,[3.44,'first'],[3.7,'20.']],[0,[4.7,'How?']],
[1,[0,"Here's"],[.3,'an'],[.38,'example.']],[1,[1.46,'$10,000,'],[2.4,'invested'],[2.92,'once,']],[1,[3.74,'growing'],[4.12,'6%'],[4.84,'a'],[5.06,'year.']],[1,[5.92,'After'],[6.1,'10'],[6.36,'years,']],[1,[7.02,'about'],[7.16,'$18,000.']],[1,[8.8,'After'],[8.98,'20,']],[1,[9.72,'about'],[9.98,'$32,000.']],
[2,[0,'After'],[.32,'30?']],[2,[1.24,'About'],[1.56,'$57,000.']],[2,[3.36,'Same'],[3.6,'money.']],[2,[4.14,'Same'],[4.35,'rate.']],[2,[5.12,"There's"],[5.26,'just'],[5.42,'more'],[5.78,'of it']],[2,[6.08,'growing.']],
[3,[0,"That's"],[.4,'compounding.']],[3,[1.82,'Growth,'],[2.2,'on'],[2.36,'top']],[3,[2.68,'of'],[2.9,'growth.']],[3,[3.76,'In'],[3.92,'real'],[4.1,'life,']],[3,[4.42,"it's"],[4.78,'never'],[5.12,'this'],[5.36,'smooth,']],[3,[5.7,'and'],[6.18,'never']],[3,[6.66,'guaranteed.']],[3,[7.86,'But'],[8,'the'],[8.12,'longer'],[8.3,'the'],[8.52,'hill,']],[3,[9.16,'the'],[9.22,'more'],[9.4,'time']],[3,[9.64,'it'],[9.78,'has.']],[3,[10.58,'Save'],[10.82,'this']],[3,[10.98,'for'],[11.16,'later.']]];
const caps=L.map(([l,...w])=>w.map(([s,x])=>[O[l]+s/K,x]));caps.forEach((c,i)=>c.end=Math.min(caps[i+1]?caps[i+1][0][0]:33.8,c[c.length-1][0]+1.2));
// [from, to, year at start, year at end]; edit.py uses the same rows
const G=[[8.6,10.79,0,0],[10.79,11.9,0,10],[11.9,13.53,10,10],[13.53,14.6,10,20],[14.6,15.65,20,20],[15.65,17.1,20,30],[17.1,18.7,30,30]];
const yr=t=>{const g=G.filter(g=>t>=g[0]).pop();return g[2]+(g[3]-g[2])*Math.min(1,(t-g[0])/(g[1]-g[0]))},R='<span style="color:#FF8A7E">';
const money=y=>'≈ $'+(Math.round(100*1.06**y)*100).toLocaleString('en-US');
const st=(x,s)=>[18.7,20.5,x,1245,`<span style="font-size:32px;margin:-10px -12px;display:block">${s}</span>`];
const T={caps,legal:30.4,note:[0,30.4,'Illustrative example: $10,000 once, at a steady 6% a year. Real returns go up and down.'],
big:[[0,2.5,118,'Its last 10 years<br>'+R+'beat its first 20</span>'],[4.4,5.15,190,'How?'],
[8.6,10.79,130,'Year 0<small style="font-size:88px;color:#fff">$10,000</small>'],[10.79,18.7,130,t=>'Year '+Math.round(yr(t))+'<small style="font-size:88px;color:#FF8A7E">'+money(yr(t))+'</small>'],
[22.6,25.6,112,'Growth on top<br>'+R+'of growth</span>'],[25.75,29.6,90,'Never this smooth.<br>'+R+'Never guaranteed.</span>'],[29.7,32.2,124,'The longer<br>'+R+'the hill…</span>'],[32.25,33.8,124,'Save this<br>for later']],
tags:[[6.5,8.6,70,400,'<i>Invested once</i>$10,000'],[18.75,20.5,70,520,'<i>First 20 years</i>+ $22,000'],[18.95,20.5,560,520,'<i>Next 10 years</i>+ $25,000','c'],st(68,'Start'),st(258,'10 years'),st(509,'20 years'),st(809,'30 years')]};
