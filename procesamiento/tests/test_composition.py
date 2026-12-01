import io
import json
import zipfile
from unittest.mock import patch

import pymupdf
import pytest
from PIL import Image
from fastapi.testclient import TestClient

from app.composition import archive_invitation, process_composition
from app.config import Settings
from app.extraction import DocumentError
from app.main import create_app
from app.schemas import PageResult, ProcessingResult


def pdf(label='DOCUMENTO'):
    with pymupdf.open() as doc:
        page=doc.new_page()
        for index in range(5):
            page.insert_text((50,80+index*20),label+' texto digital visible para verificar el orden de las paginas y su contenido.')
        return doc.tobytes()


def bundle(tmp_path, parts, invitation=None, compression=zipfile.ZIP_STORED):
    target=tmp_path/'entrada.zip'
    items=[{'archivo':name} for name,_ in parts]
    with zipfile.ZipFile(target,'w',compression=compression) as archive:
        archive.writestr('manifest.json',json.dumps({'documentos':items,'invitacion':{'archivo':invitation[0]} if invitation else None}))
        for name,content in parts+([invitation] if invitation else []):
            archive.writestr(name,content)
    return target


def test_independent_invitation_never_calls_extraction_or_ocr(tmp_path):
    source=tmp_path/'invitacion.pdf'; source.write_bytes(pdf('INVITACION'))
    settings=Settings(api_token='x'*40)
    with patch('app.composition.extract_document',side_effect=AssertionError('No transcribir')):
        with patch('app.extraction.recognize',side_effect=AssertionError('No OCR')):
            result=archive_invitation(source,tmp_path/'normalizado.pdf',settings)
    assert result.paginas[0].metodo=='sin_transcripcion'
    assert result.texto_completo==''
    assert (tmp_path/'normalizado.pdf').read_bytes()==source.read_bytes()


def test_pdf_and_images_preserve_order_and_invitation_is_separate(tmp_path):
    image=io.BytesIO(); Image.new('RGB',(200,100),'red').save(image,format='PNG')
    source=bundle(tmp_path,[('p000.png',image.getvalue()),('p001.pdf',pdf('CENTRO'))],('p002.pdf',pdf('INVITACION')))
    settings=Settings(api_token='x'*40,ocr_enabled=False)
    from app.extraction import extract_document
    def read(path,local):
        if local.input_mime=='image/png':
            return ProcessingResult(estado='completado',numero_paginas=1,duracion_total_ms=1,
                                    paginas=[PageResult(numero=1,metodo='digital',texto='PRIMERA IMAGEN',duracion_ms=1)],texto_completo='PRIMERA IMAGEN')
        return extract_document(path,local)
    with patch('app.composition.extract_document',side_effect=read) as engine:
        result=process_composition(source,tmp_path,settings)
    assert engine.call_count==2
    assert result.numero_paginas==2 and result.invitacion_paginas==1
    assert result.componentes_paginas==[1,1]
    assert result.paginas[0].texto=='PRIMERA IMAGEN'
    assert 'CENTRO' in result.paginas[1].texto
    assert 'INVITACION' not in result.texto_completo
    with pymupdf.open(tmp_path/'normalizado.pdf') as merged:
        assert len(merged)==2
        assert merged[0].get_images() and 'CENTRO' in merged[1].get_text()
    assert (tmp_path/'invitacion.pdf').read_bytes()==pdf_invitation_bytes(source)


def pdf_invitation_bytes(source):
    with zipfile.ZipFile(source) as archive:
        return archive.read('p002.pdf')


@pytest.mark.parametrize('parts,compression',[
    ([('../escape.pdf',pdf())],zipfile.ZIP_STORED),
    ([('p000.pdf',pdf())],zipfile.ZIP_DEFLATED),
])
def test_invalid_compositions_are_rejected_before_processing(tmp_path,parts,compression):
    source=bundle(tmp_path,parts,compression=compression)
    with patch('app.composition.extract_document',side_effect=AssertionError('No procesar')):
        with pytest.raises(DocumentError,match='composición'):
            process_composition(source,tmp_path,Settings(api_token='x'*40))


def test_multiple_pdfs_keep_each_file_and_internal_page_order(tmp_path):
    with pymupdf.open() as first:
        for label in ['PRIMERA_A', 'PRIMERA_B']:
            with pymupdf.open(stream=pdf(label), filetype='pdf') as part:
                first.insert_pdf(part)
        content = first.tobytes()
    source = bundle(tmp_path, [('p000.pdf', content), ('p001.pdf', pdf('SEGUNDA')), ('p002.pdf', pdf('TERCERA'))])
    result = process_composition(source, tmp_path, Settings(api_token='x'*40, ocr_enabled=False, digital_only=True))
    assert result.numero_paginas == 4
    assert result.componentes_paginas == [2, 1, 1]
    assert [label in page.texto for label, page in zip(['PRIMERA_A','PRIMERA_B','SEGUNDA','TERCERA'], result.paginas)] == [True]*4
    with pymupdf.open(tmp_path/'normalizado.pdf') as merged:
        assert len(merged) == 4
        assert all(label in page.get_text() for label, page in zip(['PRIMERA_A','PRIMERA_B','SEGUNDA','TERCERA'], merged))


def test_http_invitation_only_and_composition_packages(tmp_path):
    settings=Settings(api_token='x'*40,ocr_enabled=False)
    with TestClient(create_app(settings),client=('127.0.0.1',42000),headers={'X-Processor-Token':'x'*40}) as client:
        original=pdf('INVITACION')
        response=client.post('/procesar?normalizar=true&transcribir=false',content=original,headers={'Content-Type':'application/pdf'})
        assert response.status_code==200,response.text
        with zipfile.ZipFile(io.BytesIO(response.content)) as archive:
            data=json.loads(archive.read('resultado.json'))
            assert data['texto_completo']=='' and data['paginas'][0]['metodo']=='sin_transcripcion'
            assert archive.read('documento.pdf')==original
        source=bundle(tmp_path,[('p000.pdf',pdf())],('p001.pdf',original))
        response=client.post('/procesar?normalizar=true',content=source.read_bytes(),headers={'Content-Type':'application/zip'})
        assert response.status_code==200,response.text
        with zipfile.ZipFile(io.BytesIO(response.content)) as archive:
            assert set(archive.namelist())=={'resultado.json','documento.pdf','invitacion.pdf'}
            data=json.loads(archive.read('resultado.json'))
            assert data['invitacion_paginas']==1 and 'INVITACION' not in data['texto_completo']
            assert archive.read('invitacion.pdf')==original


def invitation_bundle(tmp_path, parts):
    target=tmp_path/'invitacion.zip'
    with zipfile.ZipFile(target,'w',compression=zipfile.ZIP_STORED) as archive:
        archive.writestr('manifest.json',json.dumps({'documentos':[],'invitacion':None,'invitacion_partes':[{'archivo':n} for n,_ in parts]}))
        for name,content in parts:
            archive.writestr(name,content)
    return target


def test_invitation_in_parts_is_merged_without_transcription(tmp_path):
    image=io.BytesIO(); Image.new('RGB',(200,300),'blue').save(image,format='PNG')
    source=invitation_bundle(tmp_path,[('p000.pdf',pdf('INVITACION')),('p001.png',image.getvalue())])
    settings=Settings(api_token='x'*40,transcribe=False,generate_pdf=True)
    with patch('app.composition.extract_document',side_effect=AssertionError('No transcribir')):
        result=process_composition(source,tmp_path,settings)
    assert result.numero_paginas==2 and [p.numero for p in result.paginas]==[1,2]
    assert all(p.metodo=='sin_transcripcion' for p in result.paginas) and result.texto_completo=='\f'
    with pymupdf.open(tmp_path/'normalizado.pdf') as doc:
        assert doc.page_count==2


def test_invitation_parts_accept_multiple_pdfs_and_require_no_transcription(tmp_path):
    source=invitation_bundle(tmp_path,[('p000.pdf',pdf('A')),('p001.pdf',pdf('B'))])
    result=process_composition(source,tmp_path,Settings(api_token='x'*40,transcribe=False))
    assert result.numero_paginas == 2
    image=io.BytesIO(); Image.new('RGB',(50,50)).save(image,format='PNG')
    source=invitation_bundle(tmp_path,[('p000.pdf',pdf('A')),('p001.png',image.getvalue())])
    with pytest.raises(DocumentError):
        process_composition(source,tmp_path,Settings(api_token='x'*40))
    documents=bundle(tmp_path,[('p000.pdf',pdf())])
    with pytest.raises(DocumentError):
        process_composition(documents,tmp_path,Settings(api_token='x'*40,transcribe=False))
