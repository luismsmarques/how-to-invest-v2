# Notícias — piloto automático (dez 2026)

Estado a 27 dez 2026. Plugin `hti-rss-ai` **1.14.0**.

## O que mudou

| Peça | Onde | O que faz |
|---|---|---|
| Piloto automático | RSS AI Feed → Autopilot | Acorda de hora a hora e escreve um trabalho de cada vez: primeiro o resumo do dia de cada língua, depois os artigos, alternando EN/PT. **Vem desligado.** |
| Resumo do dia | automático, ou pelo piloto | Um artigo por língua com os temas das últimas 24 h (mínimo 3 temas; com menos, não escreve). |
| Source Studio | RSS AI Feed → Source Studio | Cola-se um link, um vídeo do YouTube ou um texto e sai um rascunho. Links de redes sociais são recusados com a indicação de colar o texto. |
| Instruções e tom | em cada grupo, no Studio | Tom (neutro, explicativo, análise, perguntas e respostas) e uma nota livre do editor. Ficam sempre abaixo das regras de segurança. |
| «O que isto significa para quem está a começar» | todos os artigos | Secção final em linguagem condicional. Liga-se/desliga-se no Autopilot. |
| Alertas Telegram | RSS AI Feed → Autopilot | Aviso quando os feeds param mais de 3 h, quando há falhas repetidas e, uma vez por dia, quantos rascunhos esperam revisão. Sem token e chat, não faz nada. |

## O que não mudou

- **Nada é publicado sozinho.** Tudo o que o piloto, o resumo e o Studio escrevem fica em `pending`. A revisão humana continua a ser o portão editorial.
- O validador (conselhos, tickers, língua, cópia) corre em tudo, incluindo o resumo e o Studio.
- O limite diário de gerações (`max_generations_day`, 10 por omissão) aplica-se também ao piloto. Com os valores por omissão o piloto usa 6 por dia (2 resumos + 4 artigos), o que deixa 4 para gerações manuais. Para usar mais o Studio, subir o limite nas definições.

## Ligar (depois de a versão estar no servidor)

1. Criar o bot no Telegram (@BotFather), enviar-lhe uma mensagem e obter o chat id.
2. Em RSS AI Feed → Autopilot: colar o token e o chat id, guardar, carregar em **Send a test alert**.
   Em alternativa, no `wp-config.php`: `HTI_RSSAI_TELEGRAM_TOKEN` e `HTI_RSSAI_TELEGRAM_CHAT` (têm prioridade sobre o formulário).
3. Marcar **Enabled**, escolher a hora de arranque (por omissão 6h, hora do site) e guardar.
4. Opcional: **Run one job now** para ver o primeiro rascunho sem esperar.

O campo do token nunca volta a ser mostrado no ecrã; para o trocar, escreve-se um novo.

## Cron no servidor (já feito a 26–27 dez, fora do repositório)

O WP-Cron esteve parado desde 9 set porque a linha do cPanel apontava para uma pasta morta (`~/howtoinvest.pro`). O crontab da conta `howtoinvest` tem agora:

- `* * * * *` — `wp-cron.php` em `/home/howtoinvest/public_html`
- `*/10 * * * *` — `Fetcher::run()` → `~/hti-news-fetch.log`
- `5,35 * * * *` — `Fetcher::group()` → `~/hti-news-group.log`

O piloto depende só da primeira linha.

## Deploy — atenção

- O `.cpanel.yml` **do repositório** tem `DEPLOYPATH` a apontar para `/home/howtoinvest/howtoinvest.pro/wp-content`, que já não é a pasta do site. O checkout no servidor usa um `.cpanel.yml` próprio (com `$WPCONTENT` e rsync). Convém alinhar os dois antes do próximo release; não foi alterado neste PR.
- `wp-content/mu-plugins/hti-seo-fixes.php` já está em produção (colocado à mão a 26 dez) e entra aqui para ficar versionado. O `.cpanel.yml` não copia `mu-plugins/`.

## Testes

- `php wp-content/plugins/hti-rss-ai/tests/run.php` — suite pura, verde (novos: brief, autopilot, alerts, daily-summary, source-studio).
- Teste de fumo num WordPress descartável (SQLite, Gemini e Telegram simulados): ativação, piloto desligado sem efeitos, um dia completo (2 resumos + 4 artigos, todos `pending`), Studio por link e por texto, alertas com limitação de repetição, páginas de administração sem avisos de PHP. **Não foi testado com a API real do Gemini nem em staging.**
