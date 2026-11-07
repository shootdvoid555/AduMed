// Help Center content as sent by App\Support\Help\HelpCenter, already
// filtered to what the viewer may read.

export type HelpBlock =
    | { type: 'p'; text: string }
    | { type: 'h'; text: string }
    | { type: 'note'; text: string }
    | { type: 'steps'; items: string[] }
    | { type: 'list'; items: string[] }
    | { type: 'table'; head: string[]; rows: string[][] }
    | { type: 'see'; section: string; text: string };

export type ManualSection = { id: string; title: string; blocks: HelpBlock[] };

export type FaqItem = { id: string; q: string; blocks: HelpBlock[] };

export type FaqCategory = { id: string; title: string; items: FaqItem[] };
