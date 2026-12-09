import assert from 'node:assert/strict';
import { readFileSync, writeFileSync } from 'node:fs';
import { PDFDict, PDFDocument, PDFName, StandardFonts, rgb } from '../../vendor/3neti/ballot-pdf/renderer/node_modules/pdf-lib/cjs/index.js';

const [action, source, mappingPath, output, ...args] = process.argv.slice(2);
const mapping = JSON.parse(readFileSync(mappingPath));
const fields = mapping.fields;
const fixedDate = new Date('2025-05-12T00:00:00Z');
const open = path => PDFDocument.load(readFileSync(path), { updateMetadata: false });
const save = async pdf => {
    pdf.setModificationDate(fixedDate);
    writeFileSync(output, await pdf.save({ useObjectStreams: false }), { flag: 'wx' });
};
const checkboxes = pdf => {
    const form = pdf.getForm();
    assert.deepEqual(form.getFields().map(field => field.getName()).sort(), fields.map(field => field.field_name).sort());
    return form;
};
const mark = (pdf, codes) => {
    const form = checkboxes(pdf);
    const wanted = new Set(codes);
    for (const field of fields) {
        const checkbox = form.getCheckBox(field.field_name);
        if (wanted.delete(field.candidate_code)) checkbox.check();
        else checkbox.uncheck();
    }
    assert.equal(wanted.size, 0, 'Unknown candidate code');
    return form;
};

switch (action) {
case 'bind': {
    const pdf = await open(source);
    checkboxes(pdf);
    pdf.setSubject(args[0]);
    await save(pdf);
    break;
}
case 'mark': {
    const pdf = await open(source);
    mark(pdf, args);
    await save(pdf);
    break;
}
case 'read': {
    const pdf = await open(source);
    if (args[0]) assert.equal(pdf.getSubject(), args[0], 'Ballot serial does not match this issuance');
    const form = checkboxes(pdf);
    const selected = fields.filter(field => form.getCheckBox(field.field_name).isChecked());
    writeFileSync(output, JSON.stringify(selected), { flag: 'wx' });
    break;
}
case 'finalize': {
    const pdf = await open(source);
    const [detailsPath, ...qrPaths] = args;
    const details = JSON.parse(readFileSync(detailsPath));
    checkboxes(pdf);
    const wanted = new Set(details.candidate_codes);
    for (const field of fields) {
        if (!wanted.delete(field.candidate_code)) continue;
        const { x, y, width, height } = field.circle;
        pdf.getPages()[field.page - 1].drawEllipse({ x: x + width / 2, y: y + height / 2, xScale: width * 0.36, yScale: height * 0.36, color: rgb(0, 0, 0) });
    }
    assert.equal(wanted.size, 0, 'Unknown finalized candidate code');
    for (const page of pdf.getPages()) {
        const annotations = page.node.Annots();
        for (let i = (annotations?.size() ?? 0) - 1; i >= 0; i--) {
            const annotation = annotations.lookup(i, PDFDict);
            if (annotation.get(PDFName.of('Subtype')) === PDFName.of('Widget')) annotations.remove(i);
        }
    }
    pdf.catalog.delete(PDFName.of('AcroForm'));
    pdf.catalog.lookupMaybe(PDFName.of('Names'), PDFDict)?.delete(PDFName.of('JavaScript'));
    const font = await pdf.embedFont(StandardFonts.HelveticaBold);
    for (const page of pdf.getPages()) {
        page.drawText('HISTORICAL DEMONSTRATION - NOT FOR VOTING', { x: 56, y: page.getHeight() - 35, size: 12, font, color: rgb(0.6, 0, 0) });
    }
    for (const [index, qr] of qrPaths.entries()) {
        const page = pdf.addPage([612, 792]);
        const qrImage = await pdf.embedPng(readFileSync(qr));
        page.drawText('Demo ballot verification', { x: 50, y: 735, size: 20, font });
        page.drawText(`Sinipian 10270021 | ${details.paper_ballot_serial}`, { x: 50, y: 705, size: 12, font });
        page.drawText(`Ballot Truth QR ${index + 1} / ${qrPaths.length}`, { x: 50, y: 676, size: 12, font });
        page.drawImage(qrImage, { x: 116, y: 235, width: 380, height: 380 });
    }
    await save(pdf);
    break;
}
default:
    throw new Error('Expected bind, mark, read, or finalize');
}
