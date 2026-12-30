"""Timelines for the four January/February 2027 reels: writes timeline.js, edit.py and overlay.html per folder."""
import json, pathlib, re, shutil
here = pathlib.Path(__file__).parent; O = .1
R = lambda s: f'<span style="color:#FF8A7E">{s}</span>'
def make(slug, end, words, big, note, tags, cuts, fx, legal):
    caps = []
    for l in words.strip().split("\n"):
        for g in l.split("|"):
            caps.append([[round(float(t) + O, 2), w.replace("_", " ")] for w, t in (x.rsplit("@", 1) for x in g.split())])
    T = dict(legal=legal, z=[[0, 1]], page=[], tags=tags, note=note, big=[[a, b, s, h1 + "<br>" + R(h2)] for a, b, s, h1, h2 in big])
    js = "const END=%s;const caps=%s;caps.forEach((c,i)=>c.end=Math.min(caps[i+1]?caps[i+1][0][0]:END,c[c.length-1][0]+1.2));\nconst T={caps,...%s};\n" % (end, json.dumps(caps, ensure_ascii=False), json.dumps(T, ensure_ascii=False))
    d = here / slug; (d / "timeline.js").write_text(js)
    (d / "edit.py").write_text(f"END = {end}\nCUTS = {cuts!r}\nAUDIO = [('v.mp3', {O}, 0, 40, 1.15, 1), ('music.mp3', 0, 0, 36, .16, 1), ('music.mp3', 36, 12, 3, .16, 1)] + {fx!r}\n")
    shutil.copy("/tmp/ov.html", d / "overlay.html") if pathlib.Path("/tmp/ov.html").exists() else None
C = (.5, .5)
make("aforro-balao", 36.8, """
A@0 taxa@.22 base@.58|dos@.82 Certificados@1.04 de_Aforro@1.62|está@2.28 no@2.46 máximo:@2.64|2,5%.@3.5|E@4.72 dali@5.02 não@5.26 passa.@5.6
A@6.52 taxa@6.66 segue@7.04|a@7.28 Euribor,@7.44|que@8.04 já@8.18 anda@8.36|perto@8.52 dos@8.8 3.@9|Mas@9.7 há@10.14 um@10.44 teto.@10.7
Num@11.5 exemplo@11.7|de@12.1 10_000_€,@12.36|são@13.38 cerca@13.46 de@13.8 180_€@14.08|num@15.06 ano,@15.26|já@15.78 com@16.06 o@16.24 imposto@16.38|descontado,@16.62|se@17.52 a@17.72 taxa@17.86|não@18.1 mudar.@18.28
A@19.24 partir@19.36 do@19.56|segundo@19.72 ano,@20.02|soma-se@20.66 um@20.92 prémio,@21.14|que@21.6 vai@21.68 crescendo.@21.86
E@22.74 podes@22.88 levantar@23.12|o@23.54 dinheiro@23.66|ao@23.98 fim@24.28 de@24.36 3@24.64 meses.@24.86|Só@25.72 um@25.88 cuidado:@26.06|os@26.84 juros@27.06 contam-se@27.38|de@27.98 3@28.22 em@28.44 3@28.56 meses.@28.88
Se@29.22 saíres@29.78 a@30.28 meio,@30.38|perdes@31.02 os@31.24 desse@31.38|trimestre.@31.62|Servem@32.84 mais@33.14|para@33.36 guardar@33.6|do@34.12 que@34.28 para@34.38|fazer@34.62 crescer.@34.86""",
 [(0, 4.7, 120, "A taxa bateu", "no teto"), (4.7, 9.7, 120, "Euribor:", "2,94%"), (9.7, 11.6, 120, "Mas há", "um teto"), (11.6, 14.1, 124, "10 000 €", "num ano"), (14.1, 19.3, 124, "Rendem", "cerca de 181 €"), (19.3, 22.8, 116, "Com o tempo,", "há um prémio"), (22.8, 25.75, 108, "Podes levantar", "após 3 meses"), (25.75, 29.3, 116, "Juros de", "3 em 3 meses"), (29.3, 32.8, 116, "Sair a meio?", "Perdes os juros"), (32.8, 36.8, 120, "Mais guardar", "do que crescer")],
 [[0, 11.6, "Taxa base bruta da série F em janeiro de 2027. Euribor a 3 meses: média usada no cálculo"], [11.6, 19.3, "Exemplo ilustrativo: 2,5% brutos durante todo o ano e imposto de 28%. A taxa pode descer"], [19.3, 22.8, "Pontos somados à taxa base, antes de imposto (série F)"], [22.8, 33, "Regras da série F, verificadas em dezembro de 2026"]],
 [[2.2, 11.6, 0, 655, "<b>Teto: 2,5%</b>", "l"], [14.3, 19.3, 64, 1000, "<i>Depois do imposto</i>+181 €", "c"],
  [19.7, 22.8, 64, 560, "<i>2.º ao 5.º ano</i>+0,25"], [20.4, 22.8, 400, 560, "<i>6.º ao 9.º ano</i>+0,50"], [21.1, 22.8, 64, 740, "<i>10.º e 11.º ano</i>+1,00"], [21.6, 22.8, 400, 740, "<i>14.º e 15.º ano</i>+1,75", "c"], [32.9, 36.8, 0, 655, "<b>Teto: 2,5%</b>", "l"]],
 [(0, 4.7, "teto.mp4", 0, 1, 1, 1, C, C), (4.7, 11.6, "teto.mp4", 2.2, .4, 1, 1, C, C), (11.6, 16.4, "frasco.mp4", 0, 1, 1.35, 1.35, (.5, .64), (.5, .64)), (16.4, 22.8, "frasco.mp4", 4.8, 0, 1.35, 1.5, (.5, .64), (.5, .72)), (22.8, 27.6, "frasco.mp4", 4.9, -1, 1.35, 1.35, (.5, .64), (.5, .64)), (27.6, 32.8, "frasco.mp4", .1, 0, 1.35, 1.55, (.5, .64), (.5, .68)), (32.8, 36.8, "teto.mp4", 2.2, .65, 1, 1, C, C)],
 [("frasco.mp4", 11.6, 0, 3, .5, 1)], 33)
make("ppr-forno", 36.6, """
Tens@0 menos@.3 de@.62 35_anos@.88|e@1.78 pões@2.04 2_000_€@2.32|num@3.12 PPR.@3.32|O@4.3 teu@4.42 IRS@4.58|pode@4.98 baixar@5.32 400.@5.74|Parece@6.7 perfeito.@7.06
Mas@8.2 há@8.32 uma@8.5 regra@8.74|que@9.04 pouca@9.34 gente@9.58 lê.@9.9|O@10.6 benefício@10.82|é@11.32 de@11.52 20%@11.78|do@12.44 que@12.58 entregas,@12.78|até@13.6 um@13.74 limite@13.92|que@14.18 desce@14.48|com@14.7 a@14.9 idade.@15.04
Em@15.72 troca,@15.92|o@16.6 dinheiro@16.7 fica@16.96|no@17.24 forno.@17.46|Se@18.16 o@18.3 tirares@18.42|fora@18.7 das@19.02 condições@19.18|da@19.56 lei,@19.72
devolves@20.6 o@20.86 que@20.96|poupaste@21.08 no@21.46 IRS,@21.62|mais@22.22 10%@22.84|por@23.7 cada@24 ano@24.28|que@24.48 passou.@24.7|Num@25.3 exemplo@25.66|de@26.06 400_€,@26.34|ao@27.5 fim@27.54 de@27.64 3@27.88 anos,@28.12|devolves@28.66 520.@29.04
Por@30.46 isso,@30.68|antes@31.36 de@31.56 olhares@31.68|para@31.9 o@32.12 benefício,@32.32|pensa@33.24 em@33.4 quando@33.64|vais@33.94 precisar@34.2|do@34.68 dinheiro.@34.78""",
 [(0, 4.3, 124, "2 000 €", "num PPR"), (4.3, 8.2, 120, "O teu IRS pode", "baixar 400 €"), (8.2, 10.6, 120, "Mas há", "uma regra"), (10.6, 15.75, 120, "20% do que", "entregas"), (15.75, 18.2, 116, "O dinheiro fica", "no forno"), (18.2, 22.3, 120, "Saíste antes?", "Devolves"), (22.3, 25.3, 120, "Mais 10%", "por cada ano"), (25.3, 28.6, 124, "400 €,", "3 anos depois"), (28.6, 30.4, 124, "Devolves", "520 €"), (30.4, 36.6, 116, "Quando vais", "precisar dele?")],
 [[0, 10.6, "Exemplo ilustrativo: menos de 35 anos. Depende do IRS a pagar e do limite total das deduções"], [10.6, 18.2, "Limite por ano, conforme a idade a 1 de janeiro. Regras de dezembro de 2026"], [18.2, 25.3, "Só fora das condições previstas na lei"], [25.3, 33.2, "Exemplo ilustrativo: 400 € + 30% = 520 €. Os ganhos também pagam imposto"]],
 [[5.9, 8.2, 64, 600, "<i>Menos de 35 anos</i>−400 € no IRS", "c"], [11.9, 15.75, 64, 520, "<i>Menos de 35</i>400 €"], [13.6, 15.75, 380, 520, "<i>35 a 50 anos</i>350 €"], [14.6, 15.75, 700, 520, "<i>Mais de 50</i>300 €", "c"], [26.4, 30.4, 64, 560, "<i>Poupaste</i>400 €"], [29.1, 30.4, 400, 560, "<i>Devolves</i>520 €", "c"]],
 [(0, 4.3, "abate.mp4", 4.9, -1.1, 1, 1, C, C), (4.3, 10.6, "a.png", 0, 1, 1, 1.18, C, (.5, .55)), (10.6, 15.75, "relogio.mp4", 0, 1, 1, 1, C, C), (15.75, 18.2, "a.png", 0, 1, 1.18, 1.05, (.5, .55), C), (18.2, 25.3, "abate.mp4", .9, .57, 1, 1.08, C, (.5, .55)), (25.3, 30.4, "abate.mp4", 4.95, 0, 1.08, 1.3, (.5, .55), (.5, .56)), (30.4, 36.6, "relogio.mp4", 0, .8, 1, 1.1, C, C)],
 [("abate.mp4", 18.2, .9, 4, .5, 1), ("relogio.mp4", 30.4, .5, 4.5, .35, 1)], 33.2)
make("fundo-pneu", 38, """
Ninguém@0 compra@.5|o@.84 pneu@1 suplente@1.24|no@1.66 dia@1.86 do@1.98 furo.@2.26|Com@2.92 o@3.1 dinheiro@3.24|é@3.52 igual.@3.82
O@4.7 fundo@4.76|de@4.98 emergência@5.24|é@5.76 o@6.02 teu@6.2|pneu@6.34 suplente:@6.68|dinheiro@7.56 seguro,@7.88|fácil@8.74 de@9.02 levantar,@9.22|para@10.08 quando@10.14|o@10.32 carro@10.4 avaria@10.6|ou@11.1 o@11.44 trabalho@11.6 falha.@11.82
Quanto?@12.76|Uma@13.46 regra@13.68 comum@14|é@14.32 ter@14.54 3@14.92 a@15.4 6@15.58|meses@15.96 de@16.28|despesas@16.56 essenciais.@16.96
Se@18.08 a@18.28 casa,@18.46|a@18.96 comida@19.14|e@19.4 as@19.56 contas@19.78|somam@20.08 1_000_€@20.44|por@20.92 mês,@21.12|são@21.76 entre@21.94 3@22.24|e@22.78 6_mil.@22.88
Sem@24.02 ele,@24.34|um@25 imprevisto@25.14|pode@25.54 obrigar-te@25.74|a@26.26 vender@26.36|investimentos@26.54|no@27.24 pior@27.56 dia.@27.86|E@28.2 não@28.72 tem@28.96 de@29.06|aparecer@29.18 de_uma_vez.@29.46
100_€@30.6 por@31.12 mês@31.3|fazem@31.56 1_200_€@32|num@32.68 ano.@32.94|Primeiro@33.84|o@34.18 suplente.@34.38|Depois@35.22 a@35.64 viagem.@36""",
 [(0, 2.9, 120, "No dia do furo", "já é tarde"), (2.9, 4.7, 120, "Com o dinheiro", "é igual"), (4.7, 7.5, 120, "O teu fundo de", "emergência"), (7.5, 12.8, 120, "Seguro e fácil", "de levantar"), (12.8, 18, 120, "3 a 6 meses", "de despesas"), (18, 24, 106, "No essencial:", "1 000 € por mês"), (24, 28.4, 120, "Vender", "no pior dia"), (28.4, 33.8, 120, "Aos poucos:", "100 € por mês"), (33.8, 38, 120, "Primeiro", "o suplente")],
 [[0, 12.8, "Fundo de emergência: dinheiro guardado para imprevistos"], [12.8, 18, "Regra comum, não é uma obrigação. Depende da vida de cada pessoa"], [18, 24, "Exemplo ilustrativo: 3 × 1 000 € e 6 × 1 000 €"], [24, 28.4, "Investimentos podem valer menos no dia em que precisas de vender"], [28.4, 34.2, "Exemplo ilustrativo: 12 × 100 €, sem juros"]],
 [[22.2, 24, 64, 560, "<i>3 meses</i>3 000 €"], [22.9, 24, 420, 560, "<i>6 meses</i>6 000 €", "c"], [32, 33.8, 64, 560, "<i>Num ano</i>1 200 €", "c"]],
 [(0, 4.7, "furo.mp4", 0, 1, 1, 1, C, C), (4.7, 9.6, "suplente.mp4", 0, 1, 1.25, 1.25, (.5, .7), (.5, .7)), (9.6, 12.8, "suplente.mp4", 4.9, 0, 1.25, 1.35, (.5, .7), (.5, .7)), (12.8, 18, "suplente.png", 0, 1, 1.35, 1.6, (.5, .7), (.5, .68)), (18, 24, "suplente.png", 0, 1, 1.6, 1.35, (.5, .68), (.5, .7)), (24, 28.4, "vazio.png", 0, 1, 1.5, 1.7, (.5, .68), (.5, .7)), (28.4, 33.3, "suplente.mp4", 0, 1, 1.25, 1.25, (.5, .7), (.5, .7)), (33.3, 38, "suplente.mp4", 4.9, 0, 1.25, 1.4, (.5, .7), (.5, .69))],
 [("furo.mp4", 0, 0, 4.7, .5, 1), ("suplente.mp4", 4.7, 0, 4.8, .4, 1), ("suplente.mp4", 28.4, 0, 4.8, .4, 1)], 34.2)
make("fraude-moeda", 36.6, """
10%@0 ao@.72 mês,@.92|garantido.@1.72|Já@2.56 viste@2.72|esta@2.9 promessa?@3.08|Faz@4.06 a@4.14 conta.@4.32
Se@5.06 fosse@5.12 verdade,@5.34|1_000_€@6.18 passavam@6.7|a@7.22 mais@7.42 de@7.64|90_milhões@8|em@8.88 10@9.3 anos.@9.58|Há@10.48 4@10.66 sinais@10.98|que@11.36 se@11.44 repetem.@11.64
Um:@12.5|contactam-te@13.08|do@13.8 nada.@14.02|Dois:@14.82|prometem@15.46 ganhos@15.84|altos,@16.24|sem@16.92 risco.@17.08|Três:@17.74|tens@18.5 de@18.68 decidir@18.92 já,@19.38|e@19.72 sem@20.06 falar@20.26|com@20.56 ninguém.@20.76
Quatro:@21.4|mostram@22.24 alguém@22.52|famoso,@22.8|num@23.54 vídeo@23.74|que@24.16 pode@24.4|ser@24.56 falso.@24.82
Antes@25.62 de@25.82|mandares@25.94 dinheiro,@26.3|procura@26.94 o@27.18 nome@27.22|da@27.38 empresa@27.52|na@27.92 lista@28.1|de@28.36 entidades@28.54|autorizadas@28.88|da@29.54 CMVM.@29.86
Se@30.96 não@31.14 a@31.3|encontrares,@31.4|não@32.16 avances.@32.44|E@33.34 envia@33.5 isto@33.76|a@33.98 quem@34.2 precisa@34.34|de@34.72 ver.@34.94""",
 [(0, 4, 120, "10% ao mês,", "garantido?"), (4, 6.2, 124, "Faz", "a conta"), (6.2, 8, 124, "1 000 €", "em 10 anos"), (8, 10.5, 116, "Mais de", "90 milhões"), (10.5, 25.6, 116, "4 sinais", "que se repetem"), (25.6, 30.95, 116, "Procura na lista", "da CMVM"), (30.95, 33.3, 120, "Não está lá?", "Não avances"), (33.3, 36.6, 116, "Envia a quem", "precisa de ver")],
 [[0, 10.5, "Conta: 1 000 € a crescer 10% por mês durante 120 meses = cerca de 92,7 milhões"], [10.5, 25.6, "Sinais de alerta divulgados pela CMVM, a entidade que supervisiona os investimentos em Portugal"], [25.6, 33.3, "Linha de apoio ao investidor da CMVM: 800 205 339"]],
 [[13, 25.6, 64, 500, "<i>Sinal 1</i>Contacto do nada", "s"], [15.4, 25.6, 64, 670, "<i>Sinal 2</i>Ganhos altos, sem risco", "s"], [18.4, 25.6, 64, 840, "<i>Sinal 3</i>Decidir já, em segredo", "s"], [22.2, 25.6, 64, 1010, "<i>Sinal 4</i>Famosos em vídeos falsos", "s"]],
 [(0, 7, "folha.mp4", 0, .1, 1, 1.06, C, C), (7, 10.5, "folha.mp4", .7, 1.2, 1.06, 1.06, C, C), (10.5, 25.6, "telefone.png", 0, 1, 1, 1.2, C, (.5, .52)), (25.6, 30.95, "folha.mp4", 4.95, 0, 1.0, 1.08, C, C), (30.95, 36.6, "folha.mp4", 4.95, 0, 1.12, 1.0, C, C)],
 [("folha.mp4", 7, .7, 3.4, .6, 1.2)], 33.3)
