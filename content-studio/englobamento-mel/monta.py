"""Timeline for the englobamento reel: writes timeline.js and edit.py."""
import json, pathlib
here = pathlib.Path(__file__).parent; O, END = .1, 40.2
R = lambda s: f'<span style="color:#FF8A7E">{s}</span>'
words = """
Três@0 pessoas@.28 ganham@.66|o@1.08 mesmo@1.24|em@1.52 ações:@1.74|2_000_€.@2.54|À@4.04 partida,@4.2|cada@5.02 uma@5.18 paga@5.46|560_€@5.86 de@6.88|imposto.@7.14
Mas@8.04 há@8.36 uma@8.72 cruz@8.9|no@9.34 IRS@9.46 que@9.78 muda@10.26|as@10.56 contas.@10.72|Chama-se@11.6|englobamento.@12.22
O@13.98 ganho@14.1|junta-se@14.4 ao@14.8|salário@15.08|e@15.58 paga@15.84 a@16.08 taxa@16.18|do@16.56 escalão@16.66|onde@17.02 cai.@17.24
Quem@18.1 ganha@18.26|1_200_€@18.6 brutos@19.58|por@20.06 mês@20.2|passa@20.54 a@21 pagar@21.12|393_€.@21.38
Com@23.45 1_900_€,@23.66|são@24.6 537_€.@24.92|Quase@26.6 igual.@26.78|E@27.3 com@27.8 2_500_€,@27.96|são@29.05 692_€.@29.32|Mais@31.04 do@31.42 que@31.58|antes.@31.72
A@32.66 mesma@32.78 cruz,@32.98|3@33.74 resultados.@34.04|Antes@35.55 de@35.76|entregares,@35.88|simula@36.68 as@37.06 duas@37.22|opções@37.4 no@37.94 Portal@38.14|das@38.48 Finanças.@38.68"""
caps = [[[round(float(t) + O, 2), w.replace("_", " ")] for w, t in (x.rsplit("@", 1) for x in g.split())] for l in words.strip().split("\n") for g in l.split("|")]
big = [(0, 2.6, 108, "O mesmo ganho", "3 vezes"), (2.6, 4.1, 120, "2 000 €", "em ações"), (4.1, 8.1, 112, "À partida,", "560 € cada"), (8.1, 11.6, 108, "Uma cruz", "muda as contas"), (11.6, 14, 106, "Chama-se", "englobamento"), (14, 18.15, 112, "O teu escalão", "decide a taxa"), (18.15, 21.45, 112, "1 200 € por mês", "de salário"), (21.45, 23.5, 112, "1 200 € por mês:", "paga 393 €"), (23.5, 25, 112, "1 900 € por mês", "de salário"), (25, 27.8, 112, "1 900 € por mês:", "paga 537 €"), (27.8, 29.4, 112, "2 500 € por mês", "de salário"), (29.4, 32.7, 112, "2 500 € por mês:", "paga 692 €"), (32.7, 35.5, 120, "A mesma cruz,", "3 resultados"), (35.5, END, 120, "Simula", "as 2 opções")]
A, B = 18.15, 35.5
jar = lambda t, x, y, s, v: [t, B, x, y, f"<i>{s}</i>{v}", "g"]
tags = [[6.2, 8.1, x, 1050, "560 €", "g"] for x in (216, 542, 867)] + [
 [A + .2, B, 0, 822, '<b style="right:auto;left:64px">À partida: 560 €</b>', "l"],
 jar(22.4, 216, 1120, "1 200 €/mês", "393 €"), jar(25.9, 542, 1120, "1 900 €/mês", "537 €"), jar(30.5, 867, 1120, "2 500 €/mês", "692 €")]
note = [[0, 8.1, "Exemplo ilustrativo: ações vendidas ao fim de 14 meses, taxa de 28%"], [8.1, 18.15, "Escalões do IRS para rendimentos de 2026. A escolha vale para todas as mais-valias com essa opção"], [18.15, B, "Exemplo ilustrativo: quem entrega sozinho, 14 meses de salário bruto, antes de outras deduções. Rendimentos de 2026"]]
T = dict(legal=B, z=[[0, 1]], page=[], tags=tags, note=note, big=[[a, b, s, x + "<br>" + R(y)] for a, b, s, x, y in big])
(here / "timeline.js").write_text("const END=%s;const caps=%s;caps.forEach((c,i)=>c.end=Math.min(caps[i+1]?caps[i+1][0][0]:END,c[c.length-1][0]+1.2));\nconst T={caps,...%s};\n" % (END, json.dumps(caps, ensure_ascii=False), json.dumps(T, ensure_ascii=False)))
C = (.5, .5)
cuts = [(0, 4.1, "verte.mp4", .6, 1, 1, 1, C, C), (4.1, 8.1, "iguais.mp4", 0, 1, 1, 1, C, C), (8.1, 12.9, "cascata.mp4", 0, 1, 1, 1, C, C), (12.9, 14, "cascata.mp4", 4.8, 0, 1, 1.03, C, C), (14, A, "verte.mp4", 2.0, .7, 1.12, 1.2, (.5, .6), (.5, .6)), (A, B, "frascos.mp4", 0, 1, 1, 1, C, C), (B, END, "cascata.mp4", .2, 1, 1.08, 1, C, C)]
fx = [("verte.mp4", 0, .6, 4.1, .5, 1), ("cascata.mp4", 8.1, 0, 4.8, .4, 1), ("verte.mp4", 21.1, 2.6, 1.8, .6, 1), ("verte.mp4", 24.6, 2.6, 1.8, .6, 1), ("verte.mp4", 29.1, 2.6, 2, .6, 1)]
(here / "edit.py").write_text(f"END = {END}\nCUTS = {cuts!r}\nAUDIO = [('v.mp3', {O}, 0, 40, 1.15, 1), ('music.mp3', 0, 0, 36, .16, 1), ('music.mp3', 36, 12, 4.2, .16, 1)] + {fx!r}\n")
