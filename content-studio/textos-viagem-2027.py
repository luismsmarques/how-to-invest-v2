import html,re
F='/home/claude/irs-review/index.html'; s=open(F).read()
END='Conteúdo educativo, não é aconselhamento. Vídeo e voz feitos com IA.'
V=[
("Certificados de Aforro: a taxa bateu no teto","Terça, 12 de janeiro, 19:00","Um balão de ar quente em miniatura sobe dentro de uma sala e encosta ao teto. O balão é a taxa: a Euribor continua a subir, mas ele não passa dali.",
"""A taxa base dos Certificados de Aforro está no máximo: dois e meio por cento. E dali não passa.
A taxa segue a Euribor, que já anda perto dos três. Mas há um teto.
Num exemplo de dez mil euros, são cerca de cento e oitenta euros num ano, já com o imposto descontado, se a taxa não mudar.
A partir do segundo ano, soma-se um prémio, que vai crescendo.
E podes levantar o dinheiro ao fim de três meses. Só um cuidado: os juros contam-se de três em três meses. Se saíres a meio, perdes os desse trimestre.
Servem mais para guardar do que para fazer crescer.""",
f"""A taxa base dos Certificados de Aforro está no máximo da série atual: 2,5% brutos em janeiro de 2027. A Euribor que serve de base já vai mais alta, mas há um teto.

Num exemplo de 10 000 €, são cerca de 181 € num ano, já com o imposto descontado, se a taxa não mudar. A taxa é revista a cada três meses e pode descer.

Como funcionam, passo a passo: howtoinvest.pro/pt/learn/certificados-de-aforro-explicados

Exemplo ilustrativo. {END}

#certificadosdeaforro #poupança #literaciafinanceira"""),
("PPR: o que acontece se abrires o forno cedo demais","Terça, 19 de janeiro, 19:00","Um bolo cresce no forno. Alguém abre a porta antes do tempo e o bolo abate. O bolo é o dinheiro no PPR, e o relógio do forno são os anos que faltam.",
"""Tens menos de trinta e cinco anos e pões dois mil euros num PPR. O teu IRS pode baixar quatrocentos. Parece perfeito.
Mas há uma regra que pouca gente lê.
O benefício é de vinte por cento do que entregas, até um limite que desce com a idade.
Em troca, o dinheiro fica no forno.
Se o tirares fora das condições da lei, devolves o que poupaste no IRS, mais dez por cento por cada ano que passou.
Num exemplo de quatrocentos euros, ao fim de três anos, devolves quinhentos e vinte.
Por isso, antes de olhares para o benefício, pensa em quando vais precisar do dinheiro.""",
f"""Um PPR pode baixar o teu IRS em 20% do que entregas num ano. O limite depende da idade: 400 € para quem tem menos de 35 anos, 350 € dos 35 aos 50, e 300 € depois disso.

Mas é um acordo com prazo. Se levantares o dinheiro fora das condições da lei, devolves o que poupaste no IRS, mais 10% por cada ano que passou. O benefício também depende do IRS que tens a pagar e do limite total das deduções.

As condições todas, explicadas: howtoinvest.pro/pt/learn/o-que-e-um-ppr

Exemplo ilustrativo, com regras de dezembro de 2026. {END}

#PPR #IRS #literaciafinanceira"""),
("Fundo de emergência: o teu pneu suplente","Terça, 26 de janeiro, 19:00","Um carro parado na berma com um furo. A bagageira abre-se: numa versão está vazia, na outra tem o pneu suplente. As moedas enchem o pneu, mês a mês.",
"""Ninguém compra o pneu suplente no dia do furo. Com o dinheiro é igual.
O fundo de emergência é o teu pneu suplente: dinheiro seguro, fácil de levantar, para quando o carro avaria ou o trabalho falha.
Quanto? Uma regra comum é ter três a seis meses de despesas essenciais.
Se a casa, a comida e as contas somam mil euros por mês, são entre três e seis mil.
Sem ele, um imprevisto pode obrigar-te a vender investimentos no pior dia.
E não tem de aparecer de uma vez. Cem euros por mês fazem mil e duzentos num ano.
Primeiro o suplente. Depois a viagem.""",
f"""O fundo de emergência é o pneu suplente do teu dinheiro: não rende muito, mas evita que um imprevisto te obrigue a vender investimentos no pior momento.

Uma regra comum é ter três a seis meses de despesas essenciais num sítio seguro e fácil de levantar. Se gastas 1 000 € por mês no essencial, são entre 3 000 € e 6 000 €. E pode construir-se aos poucos.

Porque vem antes de investir: howtoinvest.pro/pt/learn/fundo-de-emergencia-primeiro

Exemplo ilustrativo. {END}

#fundodeemergencia #poupança #literaciafinanceira"""),
("Fraudes: a moeda de ouro que é de chocolate","Terça, 2 de fevereiro, 19:00","Uma moeda de ouro brilhante em cima da mesa. Uma unha levanta a folha dourada e por baixo é chocolate, que começa a derreter.",
"""Dez por cento ao mês, garantido. Já viste esta promessa? Faz a conta.
Se fosse verdade, mil euros passavam a mais de noventa milhões em dez anos.
Há quatro sinais que se repetem.
Um: contactam-te do nada.
Dois: prometem ganhos altos, sem risco.
Três: tens de decidir já, e sem falar com ninguém.
Quatro: mostram alguém famoso, num vídeo que pode ser falso.
Antes de mandares dinheiro, procura o nome da empresa na lista de entidades autorizadas da CMVM. Se não a encontrares, não avances.
E envia isto a quem precisa de ver.""",
f""""10% ao mês, garantido." Se fosse verdade, 1 000 € passavam a mais de 90 milhões em dez anos.

Os sinais que mais se repetem:
• contacto que não pediste, por telefone, mensagem ou redes sociais
• ganhos altos e sem risco
• pressa para decidir, sem falares com ninguém
• vídeos ou notícias falsas com pessoas conhecidas

Antes de enviares dinheiro, procura a empresa na lista de entidades autorizadas da CMVM. A linha de apoio ao investidor é o 800 205 339.

Como reconhecer uma fraude: howtoinvest.pro/pt/learn/reconhecer-fraudes-e-sinais-de-alarme

{END}

#burlas #fraude #literaciafinanceira"""),
]
o='<section id="videos-viagem"><div class="g"><p class="meta">Por aprovar. Nada foi gravado nem agendado.</p><h1>Quatro vídeos para as semanas da viagem</h1><p>Um vídeo por semana no Facebook Como Começar a Investir, com a tua voz e cerca de 40 segundos cada. Para cada um tens a data, a imagem, o texto que a voz diz e a legenda da publicação.</p>'
for i,(t,d,im,v,c) in enumerate(V,1):
    w=len(v.split()); print(i,w,'palavras')
    p=lambda x,sep:''.join('<p>'+html.escape(l,quote=False).replace('\n','<br>')+'</p>' for l in x.split(sep))
    o+=f'<h2>{i}. {t}</h2><p class="meta">{d}</p><p><strong>Imagem:</strong> {im}</p><h3>O que a voz diz</h3>{p(v,chr(10))}<h3>Legenda</h3><div class="leg">{p(c,chr(10)*2)}</div>'
o+='<style>.leg{border:1px solid var(--line);border-radius:12px;padding:4px 20px;overflow-wrap:anywhere}#videos-viagem h2{margin-top:56px}</style></div></section>\n'
s=re.sub(r'<section id="videos-viagem">.*?</section>\n','',s,flags=re.S)
a='<section id="dividendos">'; assert s.count(a)==1
open(F,'w').write(s.replace(a,o+a))
