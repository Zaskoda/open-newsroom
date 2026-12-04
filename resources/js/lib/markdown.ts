/**
 * Tiny Markdown → HTML for model-written text: headings, bullet lists, paragraphs, **bold**.
 * Everything is HTML-escaped FIRST, so feed text can never inject markup into the page.
 */
const esc = (s: string) => s.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]!);
const inline = (s: string) => esc(s).replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>').replace(/(^|\W)\*([^*\n]+)\*(?=\W|$)/g, '$1<em>$2</em>');

export function markdown(src: string): string {
    const out: string[] = [];
    let list = false;
    let para: string[] = [];
    const flush = () => {
        if (para.length) out.push(`<p>${inline(para.join(' '))}</p>`);
        para = [];
    };
    for (const raw of src.split(/\r?\n/)) {
        const line = raw.trim();
        const h = line.match(/^(#{1,4})\s+(.*)$/);
        const li = line.match(/^[-*•]\s+(.*)$/);
        if (!li && list) { out.push('</ul>'); list = false; }
        if (h) { flush(); out.push(`<h${h[1].length}>${inline(h[2])}</h${h[1].length}>`); }
        else if (li) { flush(); if (!list) { out.push('<ul>'); list = true; } out.push(`<li>${inline(li[1])}</li>`); }
        else if (!line) flush();
        else para.push(line);
    }
    flush();
    if (list) out.push('</ul>');
    return out.join('\n');
}
