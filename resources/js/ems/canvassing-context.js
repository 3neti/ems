export function canvassingContext(electionId, summary) {
    const location = summary?.location;
    if (electionId !== '2025NLE' || summary?.mode !== 'domestic'
        || location?.Province !== 'BATANGAS'
        || location?.['City / municipality'] !== 'SANTA TERESITA') return null;

    return {
        authorities: [
            { authority: 'Santa Teresita Municipal Board of Canvassers (MBOC)', artifact: 'Precinct election returns', scope: 'Municipal canvassing of precinct results' },
            { authority: 'Batangas Provincial Board of Canvassers (PBOC)', artifact: 'Municipal COCs, supporting SOVs and backup media', scope: 'Provincial offices, district representative, senators and party-list' },
            { authority: 'COMELEC sitting as the National Board of Canvassers (NBOC)', artifact: 'Provincial COCs and supporting canvass evidence', scope: 'Senators and party-list' },
        ],
        recipients: ['Accredited dominant majority party server', 'Accredited dominant minority party server'],
        sources: [
            { title: 'COMELEC Resolution 11102 (2025), including Section 37', url: 'https://lawphil.net/administ/comelec/comres2025/comres_11102_2025.pdf' },
            { title: 'COMELEC Resolution 11119 (2025), citing Resolutions 11076 and 11098', url: 'https://www.comelec.gov.ph/php-tpls-attachments/2025NLE/Resolutions/com_res_11119.pdf' },
        ],
    };
}
