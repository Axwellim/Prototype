// Renderizar únicamente texto y tablas; el contenido nunca se interpreta como HTML.
export function renderTranscription(container, pages) {
    container.replaceChildren();let count=0;
    const cells=line=>{
        let value=line.trim();if(value.startsWith('|'))value=value.slice(1);if(value.endsWith('|'))value=value.slice(0,-1);
        return value.replaceAll('\\|','\u0000').split('|').map(cell=>cell.replaceAll('\u0000','|').trim());
    };
    for(const page of pages){
        const section=document.createElement('section');section.dataset.transcriptionPage=page.numero;
        if(pages.length>1){const heading=document.createElement('h3');heading.className='h6';heading.textContent=`Página ${page.numero}`;section.append(heading);}
        const lines=page.texto.split(/\r?\n/);let plain=[];
        const flush=()=>{if(!plain.length)return;const p=document.createElement('p');p.className='formatted-prose';p.textContent=plain.join('\n');section.append(p);plain=[];};
        for(let i=0;i<lines.length;i++){
            const headings=cells(lines[i]);const separator=i+1<lines.length?cells(lines[i+1]):[];
            if(headings.length<2||headings.length>20||headings.length!==separator.length||!separator.every(cell=>/^:?-{3,}:?$/.test(cell))){plain.push(lines[i]);continue;}
            flush();const wrapper=document.createElement('div');wrapper.className='transcription-table-scroll';
            const table=document.createElement('table');table.className='table table-bordered table-sm';
            const head=document.createElement('thead'),body=document.createElement('tbody'),header=document.createElement('tr');
            headings.forEach(label=>{const th=document.createElement('th');th.scope='col';th.textContent=label;header.append(th);});head.append(header);table.append(head,body);i++;
            while(i+1<lines.length&&lines[i+1].includes('|')){
                const values=cells(lines[i+1]);if(values.length!==headings.length)break;
                const row=document.createElement('tr');values.forEach(value=>{const td=document.createElement('td');td.textContent=value;row.append(td);});body.append(row);i++;
            }
            wrapper.append(table);section.append(wrapper);count++;
        }
        flush();container.append(section);
    }
    return count;
}
