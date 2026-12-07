/** Renders plain lesson text safely: blank lines split paragraphs, lines starting with "> " become a note. No HTML is interpreted. */
export function RichText({ text }: { text: string }) {
    const blocks = text.split(/\n{2,}/).filter((b) => b.trim() !== '');

    return (
        <div className="space-y-4 text-base leading-relaxed">
            {blocks.map((block, i) =>
                block.startsWith('> ') ? (
                    <p key={i} className="border-amber bg-amber/10 rounded-r-md border-l-4 px-4 py-2 text-sm">
                        {block.replace(/^> /gm, '')}
                    </p>
                ) : (
                    <p key={i} className="whitespace-pre-line">
                        {block}
                    </p>
                ),
            )}
        </div>
    );
}
