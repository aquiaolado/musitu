#!/usr/bin/env python3
"""Lê os concertos publicados nas agendas das câmaras municipais e noutras fontes.

Fontes:
  1. Os sites de todas as câmaras municipais (lista tirada da Wikidata, com coordenadas).
  2. As fontes juntadas à mão em data/fontes.json (casas de fado, festivais, filarmónicas, salas…).

Para cada site: abre a página inicial, encontra a agenda, e lê os eventos em qualquer
um destes formatos: JSON-LD (schema.org Event), calendário .ics, ou a API do plugin
«The Events Calendar» do WordPress. Se a agenda não tiver dados estruturados, abre as
páginas de cada evento que pareça um concerto. Fica só o que é música.

É incremental: um site com concertos é relido todos os dias; os outros de 7 em 7 dias.
Grava data/concertos_fontes.json, que o site junta à agenda.
"""
import calendar, concurrent.futures as cf, hashlib, json, os, re, sys, time, urllib.parse
from datetime import date, timedelta

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from agendas_musicos import DADOS, Ligacoes, diz, evento, jsonld, norm, obter  # noqa: E402
import agendas_musicos as am  # noqa: E402
from recolher import MUSICA, NAO_INICIO, NAO_MUSICA, distrito, limpar_titulo, sparql, titulo_mau  # noqa: E402

AGENDA = re.compile(r"agenda|eventos?\b|programa(cao|ção)?|espetaculos|cultura", re.I)
NAO_AGENDA = re.compile(r"formulario|rss|desporto|atendimento|marcacao|regulamento|candidatura|\.pdf|login|contacto|noticia-|/en/|/es/|/fr/|lang=en", re.I)
VERSAO = 8  # quando o leitor melhora, sobe-se este número e todas as fontes são relidas
ORCAMENTO = 30 * 60  # segundos; o que não couber fica para amanhã
HOJE = date.today().isoformat()
am.UA = "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36 Musitu/1.0"


def municipios():
    """Câmaras municipais portuguesas com site e coordenadas (Wikidata), com cópia local."""
    cam = os.path.join(DADOS, "_municipios.json")
    q = """SELECT ?m ?l ?site ?coord WHERE { ?m wdt:P31 wd:Q13217644; wdt:P856 ?site; wdt:P625 ?coord; rdfs:label ?l FILTER(LANG(?l)='pt') }"""
    try:
        res = {}
        for b in sparql(q):
            lon, lat = map(float, re.findall(r"[-\d.]+", b["coord"]["value"])[:2])
            res.setdefault(b["l"]["value"], {"n": b["l"]["value"], "web": b["site"]["value"], "lat": lat, "lon": lon, "tipo": "câmara"})
        if len(res) > 250:
            json.dump(res, open(cam, "w", encoding="utf-8"), ensure_ascii=False, indent=0)
            diz(f"Wikidata: {len(res)} câmaras municipais com site")
            return res
    except Exception as e:
        diz(f"Wikidata falhou ({e}); uso a lista guardada")
    try:
        return json.load(open(cam, encoding="utf-8"))
    except Exception:
        return {}


# ------------------------------------------------------------------ formatos
def ics(texto, terra):
    texto = re.sub(r"\r?\n[ \t]", "", texto)
    out = []
    for bloco in re.findall(r"BEGIN:VEVENT(.*?)END:VEVENT", texto, re.S):
        campo = lambda k: (re.search(rf"^{k}(?:;[^:\n]*)?:(.*)$", bloco, re.M) or [None, ""])[1].strip().replace("\\,", ",").replace("\\n", " ")
        m = re.match(r"(\d{4})(\d{2})(\d{2})(?:T(\d{2})(\d{2}))?", campo("DTSTART"))
        if not m:
            continue
        ini = f"{m[1]}-{m[2]}-{m[3]}" + (f"T{m[4]}:{m[5]}" if m[4] else "")
        out.append({"name": campo("SUMMARY"), "startDate": ini, "url": campo("URL"), "description": campo("DESCRIPTION")[:400],
                    "location": {"name": campo("LOCATION").split(",")[0], "address": {"addressLocality": terra, "addressCountry": "PT"}}})
    return out


def tribe(raiz, terra):
    u = f"{raiz}/wp-json/tribe/events/v1/events?per_page=50&start_date={HOJE}"
    try:
        d = json.loads(am.urllib.request.urlopen(am.urllib.request.Request(u, headers={"User-Agent": am.UA}), timeout=15).read())
    except Exception:
        return None
    out = []
    for e in d.get("events", []):
        v = e.get("venue") or {}
        v = v if isinstance(v, dict) else {}
        loc = {"name": v.get("venue", ""), "address": {"addressLocality": v.get("city") or terra, "addressCountry": "PT"}}
        if v.get("geo_lat"):
            loc["geo"] = {"latitude": v["geo_lat"], "longitude": v["geo_lng"]}
        cats = " ".join(c.get("name", "") for c in e.get("categories", []))
        out.append({"name": re.sub(r"<[^>]+>", "", e.get("title", "")), "startDate": e.get("start_date", "").replace(" ", "T"),
                    "url": e.get("url", ""), "description": re.sub(r"<[^>]+>", " ", e.get("description", ""))[:400] + " " + cats,
                    "location": loc, "image": (e.get("image") or {}).get("url", "") if isinstance(e.get("image"), dict) else "",
                    "offers": {"price": "0" if str(e.get("cost", "")).lower() in ("0", "gratuito", "grátis", "free", "entrada livre") else ""}})
    return out


MESES = {m: i + 1 for i, m in enumerate("janeiro fevereiro marco abril maio junho julho agosto setembro outubro novembro dezembro".split())}


def mic_pt():
    """Agenda do MIC.PT (música de compositores portugueses): página sem dados estruturados, lida pelo texto."""
    import html as H
    try:
        h = obter("https://www.mic.pt/noticias?where=8&what=4", timeout=40)[0]
    except Exception as e:
        diz(f"MIC.PT falhou ({e})")
        return []
    t = re.sub(r"(?i)<br\s*/?>|</(p|div|h\d|blockquote|li|tr)>", "\n", h)
    linhas = [re.sub(r"\s+", " ", H.unescape(x)).strip() for x in re.sub(r"<[^>]+>", " ", t).split("\n")]
    linhas = [x for x in linhas if x]
    out, ano = [], date.today().year
    for i, x in enumerate(linhas):
        m = re.match(r"(\d{4}) · ([a-zç]+)", x)
        if m:
            ano = int(m[1]); continue
        m = re.match(r"(\d{1,2})(?: e \d{1,2})? de ([A-Za-zçÇ]+)(?: de (\d{4}))?,? (\d{1,2})h(\d{2})?", x)
        if not m or norm(m[2]) not in MESES or i == 0 or i + 1 >= len(linhas):
            continue
        y = int(m[3] or ano)
        d = f"{y}-{MESES[norm(m[2])]:02d}-{int(m[1]):02d}"
        sala = linhas[i + 1]
        partes = [p.strip() for p in sala.split(",")]
        out.append({"@type": "MusicEvent", "name": linhas[i - 1].replace(" • ", " · ")[:160], "startDate": f"{d}T{int(m[4]):02d}:{m[5] or '00'}",
                    "url": "https://www.mic.pt/noticias?where=8&what=4",
                    "location": {"name": partes[0], "address": {"addressLocality": partes[-1] if len(partes) > 1 else "", "addressCountry": "PT"}}})
    diz(f"MIC.PT: {len(out)} concertos na agenda")
    return out


def microdados(h, base):
    """Eventos marcados com microdados schema.org (itemtype=…/Event), como na Ticketline."""
    import html as H
    out = []
    pos = [m.start() for m in re.finditer(r'<[a-z]+\b[^>]*itemtype="https?://schema\.org/\w*Event"', h)]
    for i, p0 in enumerate(pos):
        b = h[p0:pos[i + 1] if i + 1 < len(pos) else p0 + 6000]
        campo = lambda k: (re.search(rf'itemprop="{k}"[^>]*content="([^"]+)"', b) or re.search(rf'itemprop="{k}"[^>]*>(.*?)</', b, re.S) or [None, ""])[1]
        limpa = lambda x: re.sub(r"\s+", " ", H.unescape(re.sub(r"<[^>]+>", " ", x or ""))).strip()
        u = re.search(r'href="([^"]+)"[^>]*itemprop="url"|itemprop="url"[^>]*href="([^"]+)"', b)
        cats = limpa((re.search(r'class="[^"]*categor[^"]*"[^>]*>(.*?)</', b, re.S) or [None, ""])[1])
        img = re.search(r'(?:data-src-original|src)="(https?://[^"]+)"', b)
        out.append({"name": limpa(campo("name")), "startDate": limpa(campo("startDate")), "url": junta(base, (u[1] or u[2]) if u else ""),
                    "keywords": cats, "image": img[1] if img else "", "location": {"name": limpa(campo("location")), "address": {"addressCountry": "PT"}}})
    return [e for e in out if e["name"] and e["startDate"]]


def sessoes_ticketline(hp):
    """Sessões da página de um evento da Ticketline: [(data ISO com hora, sala, terra)].
    Cada sessão é uma ligação …/sessao/<id>_<id>_<instante> com «mês, dia, dia da semana, hora, sala, terra, preço».
    (A terra não se procura no texto da página: a página traz a lista de todas as salas do país e apanhava-se a errada.)"""
    import html as H
    out = []
    for m in re.finditer(r'<a\b[^>]*href="[^"]*/sessao/[^"]*?_(\d{9,11})"[^>]*>(.*?)</a>', hp, re.S):
        partes = [re.sub(r"\s+", " ", H.unescape(x)).strip() for x in re.findall(r">([^<>]+)<", ">" + m[2] + "<")]
        partes = [x for x in partes if x]
        i = next((k for k, x in enumerate(partes) if re.fullmatch(r"\d{1,2}[:h]\d\d", x)), None)
        if i is None or i + 1 >= len(partes):
            continue
        sala = partes[i + 1]
        terra = partes[i + 2] if i + 2 < len(partes) and not re.search(r"\d|€|comprar|esgotad", partes[i + 2], re.I) else ""
        quando = time.strftime("%Y-%m-%dT%H:%M", time.gmtime(int(m[1])))
        out.append((quando, sala, terra))
    return out


def esgotados_na_pagina(h, base):
    """Endereços dos eventos marcados «Esgotado» numa lista de cartões (BOL: <div class="item-montra"> com label-esgotado)."""
    out = set()
    for bloco in re.split(r'<div class="item-montra', h)[1:]:
        if "label-esgotado" in bloco[:4000]:
            m = re.search(r'href="([^"]*/Comprar/Bilhetes/[^"]+)"', bloco)
            if m:
                out.add(junta(base, m[1]).rstrip("/"))
    return out


def marcar_esgotados(h, base, evs):
    esg = esgotados_na_pagina(h, base)
    if esg:
        for e in evs:
            if str(e.get("url", "")).rstrip("/") in esg:
                e["_b"] = "esgotado"
    return evs


def bilhetes_ticketline(hp):
    """Preço mais baixo e esgotado de cada sessão, a partir do calendário (JSON) da página de um evento da Ticketline:
    {instante unix: (preço mínimo ou None, "esgotado" ou "")}. Só conta como esgotado a marca da própria Ticketline
    (dynamicFlagList com code «soldout» ou primaryBlockingFlag), não o número de lugares."""
    out = {}
    m = re.search(r'data-name="calendar-data">\s*(.*?)\s*</script>', hp, re.S)
    if not m:
        return out
    try:
        sess = json.loads(m[1])
    except Exception:
        return out
    for x in sess if isinstance(sess, list) else []:
        try:
            t = int((x.get("id") or {}).get("datetime") or x.get("startDate"))
        except Exception:
            continue
        try:
            preco = float(x.get("lowestPrice"))
        except Exception:
            preco = None
        flags = " ".join(str(f.get("code", "")) + " " + str(f.get("name", "")) for f in x.get("dynamicFlagList") or [] if isinstance(f, dict))
        flags += " " + str(x.get("primaryBlockingFlag") or "")
        out[t] = (preco if preco and preco < 9999 else None, "esgotado" if re.search(r"sold_?out|esgotad", flags, re.I) else "")
    return out


def ticketline(fonte, cidades, salas, cache_f):
    """Ticketline: a pesquisa por mês (/pesquisa/?month=&year=&page=) tem microdados de cada evento, com a categoria.
    Ficam os de «Música» (não os de «Musical»). A terra vem da página do evento, sessão a sessão: uma digressão
    dá um concerto por sessão, cada um na sua sala e terra. As salas já conhecidas ficam guardadas (salas2)."""
    base, hoje = "https://www.ticketline.pt", date.today()
    por_sala = {norm(s["n"]): s.get("c", "") for s in salas.values() if s.get("c")}
    cache_f.pop("salas", None)  # a lista antiga tinha terras erradas (Oliveira de Azeméis em quase todas)
    memo = cache_f.setdefault("salas2", {})
    brutos, t0 = [], time.time()
    for k in range(6):  # este mês e os cinco seguintes
        mes, ano = (hoje.month - 1 + k) % 12 + 1, hoje.year + (hoje.month - 1 + k) // 12
        for pag in range(30):
            if time.time() - t0 > 600:
                break
            try:
                h = obter(f"{base}/pesquisa/?month={mes}&year={ano}&page={pag}", timeout=30)[0]
            except Exception:
                break
            evs = microdados(h, base)
            if not evs:
                break
            brutos += [e for e in evs if re.search(r"\bmusica\b|concerto|fado", norm(e["keywords"]))]
    out, abertas = [], 0
    for e in {e["url"] or e["name"] + e["startDate"]: e for e in brutos}.values():
        sala = e["location"]["name"]
        terra = memo.get(sala) or por_sala.get(norm(sala), "")
        sess, bil = [], {}
        if e["url"] and abertas < 200 and time.time() - t0 < 1200 and ("," in sala or not terra):
            abertas += 1
            try:
                hp = obter(e["url"], timeout=20)[0]
                sess, bil = sessoes_ticketline(hp), bilhetes_ticketline(hp)
            except Exception:
                sess = []
            for _, s_, t_ in sess:
                if s_ and t_:
                    memo[s_] = t_
        if not sess:
            if not terra:
                continue  # sem terra certa não entra
            sess = [(e["startDate"], sala, terra)]
        for quando, s_, t_ in sess:
            t_ = t_ or memo.get(s_) or por_sala.get(norm(s_), "")
            if not t_:
                continue
            if t_ == t_.lower() or t_ == t_.upper():
                t_ = " ".join(w if w in ("de", "do", "da", "dos", "das", "e") else w.capitalize() for w in t_.lower().split())
            x = dict(e, startDate=quando, location={"name": s_, "address": {"addressLocality": t_, "addressCountry": "PT"}})
            x["@type"] = "MusicEvent"
            # preço e esgotado da sessão (o instante da sessão está em UTC no endereço; quando vem da pesquisa, a mais próxima)
            if bil:
                try:
                    alvo = calendar.timegm(time.strptime(quando[:16], "%Y-%m-%dT%H:%M")) if "T" in quando else calendar.timegm(time.strptime(quando[:10] + "T20:00", "%Y-%m-%dT%H:%M"))
                except Exception:
                    alvo = None
                k = min(bil, key=lambda t: abs(t - alvo)) if alvo else None
                if k is not None and abs(k - alvo) < 36 * 3600:
                    preco, b = bil[k]
                    x["offers"] = {"price": preco if preco is not None else "", "availability": "https://schema.org/SoldOut" if b else ""}
                    if b:
                        x["_b"] = b
            out.append(x)
    diz(f"Ticketline: {len(brutos)} eventos de música lidos, {abertas} páginas de eventos abertas, {len(out)} sessões")
    return out


def songkick(fonte):
    """Songkick: a agenda de cada zona («metro area») tem JSON-LD MusicEvent, 50 por página. Ficam só os de Portugal.
    Os títulos vêm como «Artista @ Sala»: fica o nome dos artistas (estrangeiros também entram nos concertos)."""
    out, t0 = [], time.time()
    for metro in fonte.get("metros", []):
        for pag in range(1, 16):
            if time.time() - t0 > 600:
                break
            try:
                h = obter(f"https://www.songkick.com/metro-areas/{metro}?page={pag}", timeout=30)[0]
            except Exception:
                break
            evs = [e for e in jsonld(h) if "Event" in str(e.get("@type", ""))]
            if not evs:
                break
            for e in evs:
                loc = e.get("location") or {}
                pais = norm(str((loc.get("address") or {}).get("addressCountry", "")))
                if pais and pais not in ("portugal", "pt"):
                    continue
                artistas = [p.get("name", "") for p in (e.get("performer") or []) if isinstance(p, dict) and p.get("name")]
                nome = " + ".join(artistas[:4]) if artistas else re.split(r" @ | at ", str(e.get("name", "")))[0]
                e = dict(e, name=nome, url=str(e.get("url", "")).split("?")[0])
                e["@type"] = "MusicEvent"
                out.append(e)
    diz(f"Songkick: {len(out)} concertos em Portugal")
    return out


def livenation(fonte):
    """Live Nation Portugal: a pesquisa da página inicial (/__api/search/events) dá todos os eventos, com sala e cidade.
    Ficam de fora os de comédia e «Outro» (espetáculos de carros, etc.)."""
    out = []
    for pag in range(1, 6):
        try:
            d = json.loads(obter_txt(f"https://www.livenation.pt/__api/search/events?culture=pt-PT&page={pag}"))
        except Exception as e:
            diz(f"Live Nation falhou ({type(e).__name__})")
            break
        docs = d.get("documents") or []
        novos = 0
        for x in docs:
            gen = {g.get("key") for g in x.get("genres") or []}
            if not gen or gen <= {"comedy", "other"} or x.get("isDeleted"):
                continue
            v = x.get("venue") or {}
            dia = str(x.get("eventDate", ""))[:10]
            hora = x.get("showTime") or ""
            u = "https://www.livenation.pt" + x["url"] if str(x.get("url", "")).startswith("/") else x.get("url", "")
            if any(e["url"] == u for e in out):
                continue
            novos += 1
            out.append({"@type": "MusicEvent", "name": x.get("name", ""), "startDate": dia + (f"T{hora}" if re.fullmatch(r"\d\d:\d\d", hora) else ""),
                        "url": u, "image": x.get("image", ""),
                        "location": {"name": v.get("name", ""), "address": {"addressLocality": v.get("city", ""), "addressCountry": v.get("country", "PT")}}})
        if not novos or len(out) >= int(d.get("total") or 0):
            break
    diz(f"Live Nation: {len(out)} concertos")
    return out


MES3 = {"jan": 1, "fev": 2, "mar": 3, "abr": 4, "mai": 5, "jun": 6, "jul": 7, "ago": 8, "set": 9, "out": 10, "nov": 11, "dez": 12}


RE_DATAS = [
    re.compile(r"\b(\d{4})-(\d{2})-(\d{2})(?!\d)"),
    re.compile(r"\b(\d{1,2})[/.](\d{1,2})[/.](\d{2,4})\b"),
    re.compile(r"\b(\d{1,2})(?:\s*(?:a|e|-|·)\s*\d{1,2})?\s*(?:de\s+)?(jan|fev|mar|abr|mai|jun|jul|ago|set|out|nov|dez)[a-z]*\.?(?:,?\s*(?:de\s+)?(\d{4}))?"),
]


def data_texto(t):
    """Data de um texto: 05/12/2026, 2026-12-05, 5 de dezembro (de 2026), 5 dez. Devolve aaaa-mm-dd(Thh:mm).
    Prefere a primeira data com ano escrito (as datas soltas, «24 set», podem ser só o dia de início de uma exposição)."""
    hoje = date.today()
    n = norm(t)
    achadas = []
    for i, r in enumerate(RE_DATAS):
        for m in r.finditer(n):
            if i == 0:
                y, mo, d, tem = int(m[1]), int(m[2]), int(m[3]), True
            elif i == 1:
                d, mo, y, tem = int(m[1]), int(m[2]), int(m[3]) % 100 + 2000, True
            else:
                d, mo, tem = int(m[1]), MES3[m[2]], bool(m[3])
                y = int(m[3]) if m[3] else hoje.year + (1 if mo < hoje.month - 1 else 0)
            try:
                dt = date(y, mo, d)
                if not tem and (dt - hoje).days > 150:
                    continue  # data sem ano a mais de 5 meses: quase sempre uma notícia antiga
                achadas.append((m.start(), tem, dt, m))
            except ValueError:
                pass
    if not achadas:
        return None
    achadas.sort(key=lambda x: x[0])
    pos, tem, dt, m = next((x for x in achadas if x[1]), achadas[0])
    h = re.search(r"(?<!\d)(\d{1,2})\s*[h:]\s*(\d{2})?\b", n[m.end():m.end() + 80])
    hora = f"T{int(h[1]):02d}:{h[2] or '00'}" if h and int(h[1]) < 24 and (h[2] or "h" in h[0]) else ""
    return dt.isoformat() + hora


LIXO = re.compile(r"^(exibir evento|google agenda|adicionar|ler mais|saber mais|ver mais|ver todos?|mais info|\+ ?info|partilhar|partilha|agenda|em destaque|destaques?|proximos eventos|detalhes|inscri|bilhetes|comprar|reservar|imprimir|voltar|seguinte|anterior|todos os eventos|mais|ver no mapa|eventos? -|(musica|concertos?|teatro|danca|cinema|exposicoes?|cultura)$|\d{1,2}[:h]\d{2}$)", re.I)
CLASSE = re.compile(r'<(article|li|div|a)\b[^>]*class="([^"]*\b[\w-]*(event|evento|agenda|card|item|post|entry|destaque|teaser)[\w-]*\b[^"]*)"[^>]*>', re.I)
NAO_BLOCO = re.compile(r"menu|nav|field__item|breadcrumb|footer|header|social|cookie|lang|slick-slide|dropdown", re.I)
ETIQUETA = re.compile(r'<(span|div|p|a|li)\b[^>]*class="[^"]*(tag|categ|tipo|label|badge|genre|genero|field--name-field-category)[^"]*"[^>]*>(.*?)</\1>', re.I | re.S)


def agenda_texto(h, base, terra):
    """Agendas sem dados estruturados: cada bloco que se repete (a mesma classe pelo menos 3 vezes: «event», «card»,
    «item»…) e tem uma data e um título vira um evento. As etiquetas do bloco («Música», «Concerto») vão nas palavras-chave."""
    import html as H
    limpa = lambda x: re.sub(r"\s+", " ", H.unescape(re.sub(r"<[^>]+>", " ", x))).strip()
    por_classe = {}
    for m in CLASSE.finditer(h):
        if not NAO_BLOCO.search(m[2]):
            por_classe.setdefault(m[2], []).append(m.start())
    out = []
    for cl, pos in por_classe.items():
        if len(pos) < 3:
            continue
        for i, p0 in enumerate(pos):
            b = h[p0:pos[i + 1] if i + 1 < len(pos) else p0 + 4000][:5000]
            txt = limpa(b)
            if len(txt) < 12:
                continue
            d = data_texto(txt)
            if not d or d[:10] < HOJE:
                continue
            cands_t = [limpa(x) for x in re.findall(r"<h[1-6][^>]*>(.*?)</h[1-6]>", b, re.S | re.I)]
            cands_t += [limpa(x) for x in re.findall(r'class="[^"]*(?:title|titulo|nome|name)[^"]*"[^>]*>(.*?)</', b, re.S | re.I)]
            cands_t += sorted((limpa(x) for x in re.findall(r"<a\b[^>]*>(.*?)</a>", b, re.S | re.I)), key=len, reverse=True)
            cands_t += [x for x in re.findall(r'title="(?:Ir para )?([^"]{4,160})"', b)]
            tit = next((x for x in cands_t if len(x) >= 4 and not LIXO.match(norm(x)) and not data_texto(x)), "")
            tit = re.sub(r"^(musica|concertos?|espetaculos?|cultura)\s*[|:–-]\s*", "", tit, flags=re.I).strip()
            if len(tit) < 4:
                continue
            etiquetas = " ".join(limpa(x[2]) for x in ETIQUETA.findall(b) if len(limpa(x[2])) <= 40)
            etiquetas += " " + " ".join(re.findall(r"#\s?(\w+)", txt))
            a = re.search(r'<a\b[^>]*href="([^"#][^"]*)"', b, re.I) or (re.match(r'<a\b[^>]*href="([^"]+)"', b, re.I))
            img = re.search(r'<img\b[^>]*(?:data-lazy|data-src|src)="([^"]+)"', b, re.I)
            out.append({"name": tit[:160], "startDate": d, "url": junta(base, a[1]) if a else base, "description": "",
                        "keywords": etiquetas.strip(), "image": junta(base, img[1]) if img else "",
                        "location": {"name": "", "address": {"addressLocality": terra, "addressCountry": "PT"}}})
    vistos = set()
    return [e for e in out if not ((e["name"], e["startDate"]) in vistos or vistos.add((e["name"], e["startDate"])))]


class _No:
    __slots__ = ("tag", "at", "filhos", "pai")

    def __init__(self, tag, at, pai):
        self.tag, self.at, self.filhos, self.pai = tag, at, [], pai

    def texto(self, partes=None):
        partes = [] if partes is None else partes
        for f in self.filhos:
            if isinstance(f, str):
                partes.append(f)
            elif f.tag not in ("script", "style", "noscript"):
                f.texto(partes)
                if f.tag in ("p", "div", "li", "br", "h1", "h2", "h3", "h4", "h5", "span", "a", "time"):
                    partes.append("\n")
        return partes

    def todos(self, tag=None):
        for f in self.filhos:
            if not isinstance(f, str):
                if tag is None or f.tag == tag:
                    yield f
                yield from f.todos(tag)


VAZIOS = {"br", "img", "hr", "input", "meta", "link", "source", "wbr", "col", "area", "base", "embed", "param", "track"}


def arvore(h):
    """Árvore simples do HTML (sem bibliotecas externas), tolerante a etiquetas por fechar."""
    from html.parser import HTMLParser
    raiz = _No("raiz", {}, None)

    class P(HTMLParser):
        def __init__(s):
            super().__init__(convert_charrefs=True)
            s.atual = raiz

        def handle_starttag(s, tag, attrs):
            n = _No(tag, dict(attrs), s.atual)
            s.atual.filhos.append(n)
            if tag not in VAZIOS:
                s.atual = n

        def handle_endtag(s, tag):
            x = s.atual
            while x is not raiz and x.tag != tag:
                x = x.pai
            if x is not raiz:
                s.atual = x.pai

        def handle_data(s, d):
            s.atual.filhos.append(d)
    try:
        P().feed(h)
    except Exception:
        pass
    return raiz


def eventos_por_ligacoes(h, base, terra):
    """Leitor genérico: cada ligação com texto, e a primeira data que aparece no bloco à volta dela (até 5 níveis acima).
    O mesmo que o navegador faz no ecrã, mas no HTML. Serve para agendas feitas com listas simples (<li> sem classes)."""
    out, vistos = [], set()
    for a in arvore(h).todos("a"):
        href = a.at.get("href") or ""
        if not href or href.startswith(("#", "javascript", "mailto", "tel")):
            continue
        t = re.sub(r"\s+", " ", "".join(a.texto())).strip()
        if len(t) < 4 or len(t) > 160 or LIXO.match(norm(t)):
            t = re.sub(r"\s+", " ", a.at.get("title", "")).replace("Ir para ", "").strip()
            if len(t) < 4:
                continue
        el, bloco = a, ""
        for _ in range(5):
            x = "".join(el.texto())
            if len(re.sub(r"\s+", " ", x)) > 700:
                break
            if data_texto(x):
                bloco = x
                break
            if el.pai is None:
                break
            el = el.pai
        if not bloco:
            continue
        d = data_texto(bloco)
        if not d or d[:10] < HOJE:
            continue
        tit = t
        for c in el.todos():
            cl = c.at.get("class") or ""
            if c.tag in ("h1", "h2", "h3", "h4", "h5") or re.search(r"title|titulo|nome", cl, re.I):
                x = re.sub(r"\s+", " ", "".join(c.texto())).strip()
                if 4 <= len(x) <= 160 and not data_texto(x):
                    tit = x
                    break
        if data_texto(tit) or LIXO.match(norm(tit)):
            continue
        u = junta(base, href)
        if (tit, d) in vistos:
            continue
        vistos.add((tit, d))
        linhas = [l.strip() for l in bloco.split("\n")]
        etiquetas = " ".join(l for l in linhas if 0 < len(l) <= 25)
        img = next((i.at.get("data-lazy") or i.at.get("data-src") or i.at.get("src") for i in el.todos("img")), "")
        out.append({"name": tit[:160], "startDate": d, "url": u, "description": "", "keywords": etiquetas,
                    "image": junta(base, img) if img else "",
                    "location": {"name": "", "address": {"addressLocality": terra, "addressCountry": "PT"}}})
    return out


NAO_E = re.compile(r"\b(reel rock|cinemateca|ioga|yoga|pilates|zumba|torneio|corta-mato|caminhada|percurso pedestre|workshop|exposicao|feira|mercado|filme|conferencia|palestra|seminario|apresentacao (do|de) livro|hora do conto|futebol|futsal|basquet|desporto|xadrez|visita guiada|rastreio|formacao|missa|eucaristia)\b")


MUSICA_MAIS = re.compile(r"\b(tour|digressao|dj set|live act|hip hop|rap|rock|metal|punk|indie|kizomba|samba|soul|funk|reggae|electronica|techno|cantora?|cantautora?|fadistas?|misty fest|opera|sinfoni\w*|camerata|ensemble|big band|acustico)\b")
_MUSICOS = None


def musicos_conhecidos():
    """Nomes dos músicos do Musitu com ficha musical (MusicBrainz, Discogs ou Spotify), normalizados.
    Um título com o nome de um músico conhecido é um concerto, mesmo sem a palavra «concerto» («CAMANÉ | POP ROCK»)."""
    global _MUSICOS
    if _MUSICOS is None:
        _MUSICOS = set()
        try:
            for a in json.load(open(os.path.join(DADOS, "artistas.json"), encoding="utf-8"))["artistas"].values():
                if a.get("mb") or a.get("dg") or a.get("sp"):
                    n = re.sub(r"[^a-z0-9 ]+", " ", norm(a.get("n", ""))).split()
                    if len(n) >= 2 or (n and len(n[0]) >= 5):
                        _MUSICOS.add(" ".join(n))
        except Exception:
            pass
    return _MUSICOS


def tem_musico(titulo):
    """Nome de um músico conhecido no título: uma parte inteira do título («Dealema», «Márcia + Samuel Úria»)
    ou o começo do título («Glockenwise Vale tudo…»). No meio de uma frase não conta (há bandas chamadas «Os Comuns»)."""
    conhecidos = musicos_conhecidos()
    partes = [" ".join(re.sub(r"[^a-z0-9 ]+", " ", p).split()) for p in re.split(r"\s[|+&/–—-]\s|,|:|\s[xe]\s|\.\.\.|⟡", norm(titulo))]
    partes = [p for p in partes if p]
    if any(p in conhecidos for p in partes[:1]) or any(p in conhecidos and " " in p for p in partes[1:]):
        return True  # nomes de uma só palavra só como primeira parte («FRANK BORZAGE | DESIRE» é um filme)
    if partes:
        pal = partes[0].split()
        return any(" ".join(pal[:k]) in conhecidos for k in range(1, min(len(pal), 5)))
    return False


def e_musica(e):
    t = " ".join(str(x) for x in (e.get("name"), e.get("description", "")[:300], e.get("genre", ""), e.get("keywords", "")))
    tipo = str(e.get("@type", ""))
    nome = norm(str(e.get("name", "")))
    if "MusicEvent" in tipo:
        return True
    if NAO_MUSICA.search(nome):
        return False
    return bool(MUSICA.search(norm(t)) or MUSICA_MAIS.search(norm(t)) or tem_musico(str(e.get("name", ""))))


INGLES = {"lisbon": "Lisboa", "oporto": "Porto", "porto city": "Porto", "braga city": "Braga"}


def preparar(e, fonte):
    """Garante que o evento tem uma terra: se a agenda não diz onde é, é no concelho da fonte."""
    e = dict(e)
    m = re.match(r"(\d{4})-(\d{1,2})-(\d{1,2})(?:T(\d{1,2})[:-](\d{2}))?", str(e.get("startDate", "")))
    if m:
        e["startDate"] = f"{m[1]}-{int(m[2]):02d}-{int(m[3]):02d}" + (f"T{int(m[4]):02d}:{m[5]}" if m[4] else "")
    loc = e.get("location")
    if isinstance(loc, list):
        loc = loc[0] if loc else None
    if not isinstance(loc, dict):
        loc = {"name": str(loc or fonte.get("sala") or "")}
    loc = dict(loc)
    adr = loc.get("address")
    adr = dict(adr) if isinstance(adr, dict) else {"streetAddress": str(adr or "")}
    if norm(str(adr.get("addressLocality", ""))) in INGLES:
        adr["addressLocality"] = INGLES[norm(str(adr["addressLocality"]))]
    if not adr.get("addressLocality") and not fonte.get("nacional"):
        adr["addressLocality"] = fonte.get("cidade") or fonte["n"]
    adr.setdefault("addressCountry", "PT")
    loc["address"] = adr
    e["location"] = loc
    return e


# ------------------------------------------------------------------ leitura de um site
def ler(chave, fonte, cidades, limite):
    try:
        return _ler(chave, fonte, cidades, limite)
    except Exception as e:
        return chave, None, f"falhou: {type(e).__name__}"


def _ler(chave, fonte, cidades, limite):
    t0, evs = time.time(), []
    if fonte.get("leitor") == "ticketline":
        salas = json.load(open(os.path.join(DADOS, "concertos.json"), encoding="utf-8"))["salas"]
        cf_ = _CACHE.setdefault(chave, {})
        evs = filtrar(ticketline(fonte, cidades, salas, cf_), fonte, cidades, limite, "https://www.ticketline.pt")
        return chave, evs, "ok" if evs else "eventos sem música"
    if fonte.get("leitor") in ("songkick", "livenation"):
        brutos = songkick(fonte) if fonte["leitor"] == "songkick" else livenation(fonte)
        evs = filtrar(brutos, fonte, cidades, limite, fonte["web"])
        return chave, evs, "ok" if evs else "sem concertos"
    if fonte.get("leitor") == "mic":
        evs = [x for e in mic_pt() if (x := evento(preparar(e, fonte), cidades, HOJE, limite))]
        for x in evs:
            x["i"] = ""
        return chave, evs, "ok"
    terra = "" if fonte.get("nacional") else fonte.get("cidade") or fonte["n"]
    try:
        html, final = obter(fonte["web"])
    except Exception as e:
        return chave, None, f"site: {type(e).__name__}"
    raiz = "{0.scheme}://{0.netloc}".format(urllib.parse.urlparse(final))
    brutos = marcar_esgotados(html, final, list(jsonld(html)))
    # agenda: ligações com «agenda/eventos/programação» no endereço ou no texto
    p = Ligacoes()
    try:
        p.feed(html)
    except Exception:
        pass
    host = urllib.parse.urlparse(final).netloc
    cands, vistos = [], {final}
    for href, txt in p.links:
        u = junta(final, href)
        if not u or u in vistos:
            continue
        if re.search(r"\.ics(\?|$)|ical|webcal:", u, re.I):
            u = u.replace("webcal:", "https:")
            try:
                brutos += ics(obter_txt(u), terra)
            except Exception:
                pass
            vistos.add(u)
            continue
        if mesmo_dominio(u, final) and not NAO_AGENDA.search(u) and AGENDA.search(urllib.parse.urlparse(u).netloc.split(".")[0] + " " + u.rsplit("/", 2)[-2] + " " + u.rsplit("/", 1)[-1] + " " + txt):
            cands.append(u)
            vistos.add(u)
    cands.sort(key=prioridade)
    proprias = fonte.get("agenda") or []
    proprias = [proprias] if isinstance(proprias, str) else proprias
    cands = proprias + [c for c in cands if c not in proprias]
    if "wp-content" in html or "tribe-events" in html:
        brutos += tribe(raiz, terra) or []
    for u in cands[:max(3, len(proprias) + 1)]:
        try:
            h = obter(u)[0]
        except Exception:
            continue
        ach = marcar_esgotados(h, u, jsonld(h)) or microdados(h, u)
        brutos += ach
        if not ach:
            lidos = agenda_texto(h, u, terra) or eventos_por_ligacoes(h, u, terra)
            # agendas com várias páginas: lê também a 2.ª e a 3.ª
            for v in seguintes(h, u)[:2]:
                if time.time() - t0 > 90:
                    break
                try:
                    h2 = obter(v)[0]
                    lidos += agenda_texto(h2, v, terra) or eventos_por_ligacoes(h2, v, terra)
                except Exception:
                    pass
            brutos += lidos
            # agenda sem dados estruturados: abrir as páginas de eventos que parecem concertos
            q = Ligacoes()
            try:
                q.feed(h)
            except Exception:
                pass
            det = []
            for href, txt in q.links:
                v = junta(u, href)
                if not v or v in vistos or urllib.parse.urlparse(v).netloc != urllib.parse.urlparse(u).netloc or len(v) <= len(u):
                    continue
                if fonte.get("musica") and txt.strip() and not re.search(r"agenda|eventos?$|contact|sobre|politica|privacidade", v, re.I) or MUSICA.search(norm(txt + " " + v.replace("-", " "))):
                    det.append(v)
                    vistos.add(v)
            for v in det[:30 if fonte.get("musica") else 15]:
                if time.time() - t0 > 120:
                    break
                try:
                    for e in jsonld(obter(v)[0]):
                        e.setdefault("url", v)
                        brutos.append(e)
                except Exception:
                    pass
    if not brutos:
        return chave, [], "sem agenda legível" if not cands else "agenda sem dados estruturados"
    evs = filtrar(brutos, fonte, cidades, limite, final)
    return chave, evs, "ok" if evs else f"{len(brutos)} eventos, nenhum de música futuro"


def seguintes(h, u):
    """Ligações para as páginas seguintes da mesma agenda (?page=2, /page/2/, «Seguinte»)."""
    out = []
    for m in re.finditer(r'<a\b[^>]*href="([^"]+)"[^>]*>(.*?)</a>', h, re.S | re.I):
        v = junta(u, m[1].replace("&amp;", "&"))
        t = norm(re.sub(r"<[^>]+>", " ", m[2])).strip()
        if v and v != u and mesmo_dominio(v, u) and v not in out and (
                re.search(r"[?&](page|pagina|pag|p)=[23]\b|/page/[23]/?$", v) or t in ("seguinte", "proxima", "proximo", "mais eventos", ">", "»")):
            out.append(v)
    return out


def prioridade(u):
    """As ligações mais prováveis para a agenda primeiro: «agenda» no endereço, depois «eventos», depois o resto."""
    return (0 if re.search(r"agenda", u, re.I) else 1 if re.search(r"evento|espetaculo|programa", u, re.I) else 2, len(u))


def filtrar(brutos, fonte, cidades, limite, final):
    """Dos eventos lidos, ficam os de música, com data futura e terra conhecida (sem repetidos)."""
    evs = []
    for e in brutos:
        if NAO_E.search(norm(str(e.get("name", "")))) and "MusicEvent" not in str(e.get("@type", "")):
            continue
        if not fonte.get("musica") and not e_musica(e):
            continue
        x = evento(preparar(e, fonte), cidades, HOJE, limite)
        if not x or (re.search(r"cinemateca", norm(x["sala"])) and "MusicEvent" not in str(e.get("@type", ""))):
            continue
        img = e.get("image")
        img = img[0] if isinstance(img, list) and img else img
        img = img.get("url", "") if isinstance(img, dict) else str(img or "")
        x["i"] = img if img.startswith("http") else ""
        x["u"] = x["u"] or final
        # estado dado pela própria fonte (schema.org eventStatus): cancelado, adiado ou data mudada
        es = str(e.get("eventStatus", ""))
        if "Cancelled" in es:
            x["x"] = "cancelado"
        elif "Postponed" in es:
            x["x"] = "adiado"
        elif "Rescheduled" in es:
            pv = re.match(r"\d{4}-\d{2}-\d{2}", str(e.get("previousStartDate", "")))
            if pv and pv[0] != x["d"]:
                x["dmf"] = [pv[0]]
        import html as H
        x["n"] = limpar_titulo(H.unescape(x["n"]))
        if titulo_mau(x["n"]) or NAO_INICIO.search(norm(x["n"])) or (not fonte.get("musica") and NAO_MUSICA.search(norm(x["n"])) and not MUSICA.search(norm(x["n"]))):
            continue
        evs.append(x)
    evs = sorted({(x["d"], norm(x["n"])[:40]): x for x in evs}.values(), key=lambda x: x["d"])
    conta, out = {}, []
    for x in evs:
        k = re.sub(r"\b(seg|ter|qua|qui|sex|sab|dom)[a-z-]*\b|[^a-z]+", " ", norm(x["n"])).strip()[:30]  # sem dias da semana
        conta[k] = conta.get(k, 0) + 1
        if conta[k] <= (12 if fonte.get("leitor") in ("ticketline", "songkick", "livenation") else 3):  # na Ticketline são digressões
            out.append(x)
    return out


def mesmo_dominio(u, base):
    """O mesmo site ou um subdomínio dele (ex.: leiriagenda.cm-leiria.pt para cm-leiria.pt)."""
    def d(x):
        p = urllib.parse.urlparse(x).netloc.lower().split(":")[0].split(".")
        return ".".join(p[-3:] if len(p) >= 3 and p[-2] in ("com", "org", "gov", "edu", "net", "pt") else p[-2:])
    return d(u) == d(base)


def junta(base, href):
    """Endereço absoluto de uma ligação; ligações estragadas ficam de fora."""
    try:
        u = urllib.parse.urljoin(base, (href or "").strip()).split("#")[0]
        urllib.parse.urlparse(u).netloc
        return u if u.startswith(("http", "webcal")) else ""
    except Exception:
        return ""


def obter_txt(u):
    req = am.urllib.request.Request(u, headers={"User-Agent": am.UA})
    with am.urllib.request.urlopen(req, timeout=15) as r:
        return r.read(2_000_000).decode("utf-8", "replace")


def carregar():
    """Salas conhecidas, coordenadas das terras, lista de fontes e o que já se leu de cada uma."""
    salas = json.load(open(os.path.join(DADOS, "concertos.json"), encoding="utf-8"))["salas"]
    soma = {}
    for s in salas.values():
        if s.get("lat") and s.get("c"):
            k = norm(s["c"]); a = soma.setdefault(k, [0, 0, 0]); a[0] += s["lat"]; a[1] += s["lon"]; a[2] += 1
    cidades = {k: (v[0] / v[2], v[1] / v[2]) for k, v in soma.items() if len(k) >= 4}
    fontes = {"cm:" + k: v for k, v in municipios().items()}
    try:
        for f in json.load(open(os.path.join(DADOS, "fontes.json"), encoding="utf-8")):
            fontes["f:" + f["web"]] = f
    except Exception:
        pass
    try:  # todos os concelhos (a lista da Wikidata não traz Lisboa nem as Calhetas/Lagoas dos Açores)
        for n, la, lo in json.load(open(os.path.join(DADOS, "concelhos.json"), encoding="utf-8")):
            k = norm(re.sub(r"\s*\(.*\)", "", n))
            if len(k) >= 4 and k not in cidades:
                cidades[k] = (la, lo)
    except Exception:
        pass
    for f in fontes.values():  # a terra de cada fonte também serve para localizar os eventos
        k = norm(f.get("cidade") or f["n"])
        if f.get("lat") and k not in cidades:
            cidades[k] = (f["lat"], f["lon"])
    try:
        cache = json.load(open(os.path.join(DADOS, "_cache_fontes.json"), encoding="utf-8"))
    except Exception:
        cache = {}
    _CACHE.clear()
    _CACHE.update({k: v for k, v in cache.items()})
    return salas, cidades, fontes, cache


_CACHE = {}  # o que já se sabe de cada fonte (ex.: a terra de cada sala da Ticketline), partilhado com os leitores próprios


def gravar_saida(salas, fontes, cache):
    conc, sl = [], {}
    for k, v in cache.items():
        if k not in fontes:
            continue
        f = fontes[k]
        origem = f"agenda da Câmara Municipal de {f['n']}" if k.startswith("cm:") else f.get("n", "")
        vistos = set()
        ok, ok_nav = v.get("ok") or v.get("visto", ""), v.get("nav", "")
        for x in [dict(e, vf=ok) for e in v.get("evs", [])] + [dict(e, vf=ok_nav) for e in v.get("evs_nav", [])]:
            x = dict(x, n=limpar_titulo(x["n"]))
            if x["d"] < HOJE or (x["d"], norm(x["n"])[:40]) in vistos or titulo_mau(x["n"]):
                continue
            vistos.add((x["d"], norm(x["n"])[:40]))
            sk = "f" + hashlib.md5(f"{norm(x['sala'])}|{x['lat']:.3f}|{x['lon']:.3f}".encode()).hexdigest()[:10]
            if sk not in sl:
                perto = min((s for s in salas.values() if s.get("lat")), key=lambda s: (s["lat"] - x["lat"]) ** 2 + (s["lon"] - x["lon"]) ** 2, default={})
                sl[sk] = {"n": x["sala"] or x["cidade"], "c": x["cidade"] or perto.get("c", ""), "lat": x["lat"], "lon": x["lon"],
                          "dist": perto.get("dist", ""), "web": "", "mor": ""}
            conc.append({"n": x["n"], "s": "", "c": [], "l": sk, "d": [x["d"]], "h": x["h"], "p": x["p"], "g": x["g"], **({"b": x["b"]} if x.get("b") else {}),
                         "a": [], "i": x.get("i", ""), "pg": "", "u": x["u"], "f": origem,
                         **{k: x[k] for k in ("x", "dmf", "vf") if x.get(k)}})
    # concertos lidos no computador do Paulo (sites que bloqueiam o GitHub: Viral Agenda, AgendaLx, Resident Advisor…)
    try:
        loc = json.load(open(os.path.join(DADOS, "concertos_local.json"), encoding="utf-8"))
        if loc.get("gerado", "") >= (date.today() - timedelta(days=4)).isoformat():
            sl.update(loc.get("salas", {}))
            ja = {(x["d"][0], norm(x["n"])[:40]) for x in conc}
            novos = [dict(x, vf=x.get("vf") or loc.get("gerado", "")) for x in loc.get("concertos", []) if x["d"][0] >= HOJE and x.get("l") in sl and (x["d"][0], norm(x["n"])[:40]) not in ja
                     and not titulo_mau(x["n"]) and not NAO_INICIO.search(norm(x["n"]))]
            conc += novos
            diz(f"Computador local: {len(novos)} concertos (lidos a {loc.get('gerado')})")
    except FileNotFoundError:
        pass
    except Exception as e:
        diz(f"concertos_local.json ilegível ({type(e).__name__})")
    for s in sl.values():
        s["dist"] = distrito(s)
    # o nome da própria casa não é um concerto («museu do fado» no Museu do Fado)
    conc = [x for x in conc if norm(x["n"]).strip() != norm(x["f"]).strip()]
    json.dump(cache, open(os.path.join(DADOS, "_cache_fontes.json"), "w", encoding="utf-8"), ensure_ascii=False, separators=(",", ":"))
    json.dump({"gerado": HOJE, "salas": sl, "concertos": conc}, open(os.path.join(DADOS, "concertos_fontes.json"), "w", encoding="utf-8"),
              ensure_ascii=False, separators=(",", ":"))
    diz(f"Pronto: {len(conc)} concertos de {sum(1 for k, v in cache.items() if (v.get('evs') or v.get('evs_nav')) and k in fontes)} fontes.")


def main():
    inicio = time.time()
    salas, cidades, fontes, cache = carregar()
    limite = (date.today() + timedelta(days=300)).isoformat()
    sem7 = (date.today() - timedelta(days=7)).isoformat()
    fila = [k for k in fontes if cache.get(k, {}).get("visto", "") < sem7 or cache.get(k, {}).get("evs") or cache.get(k, {}).get("v") != VERSAO]
    fila.sort(key=lambda k: cache.get(k, {}).get("visto", ""))  # os mais antigos primeiro
    diz(f"Fontes: {len(fontes)} no total ({sum(k.startswith('cm:') for k in fontes)} câmaras), {len(fila)} a ler hoje")
    feitos = com = 0
    estados = {}
    with cf.ThreadPoolExecutor(max_workers=16) as ex:
        futs = {ex.submit(ler, k, fontes[k], cidades, limite): k for k in fila}
        try:
            for fu in cf.as_completed(futs, timeout=ORCAMENTO):
                k, evs, estado = fu.result()
                feitos += 1
                estados[estado.split(":")[0] if estado.startswith(("site", "falhou")) else estado if not estado[0].isdigit() else "eventos sem música"] = estados.get(estado.split(":")[0] if estado.startswith(("site", "falhou")) else estado if not estado[0].isdigit() else "eventos sem música", 0) + 1
                c = cache.setdefault(k, {})
                c["visto"] = HOJE
                c["v"] = VERSAO
                if evs is not None:
                    c["evs"] = evs
                    c["ok"] = HOJE  # último dia em que a fonte foi lida com sucesso (o site mostra «confirmado na fonte a …»)
                    com += bool(evs)
                    if evs:
                        diz(f"  {fontes[k]['n']}: {len(evs)} concertos")
                if feitos % 20 == 0 or feitos == len(fila):
                    diz(f"  {feitos}/{len(fila)} fontes lidas, {com} com concertos · {int(time.time() - inicio)} s")
        except cf.TimeoutError:
            diz("  Tempo esgotado: as fontes que faltam ficam para a próxima recolha")
            for f in futs:
                f.cancel()

    diz("Resumo: " + ", ".join(f"{k}: {v}" for k, v in sorted(estados.items(), key=lambda x: -x[1])))
    gravar_saida(salas, fontes, cache)


if __name__ == "__main__":
    main()
