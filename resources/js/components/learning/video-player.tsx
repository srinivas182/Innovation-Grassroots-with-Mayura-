/** YouTube/Vimeo play in a privacy-friendly embed; other https files in a native player that loads nothing until play. */
export function VideoPlayer({ url, title }: { url: string; title: string }) {
    const yt = url.match(/(?:youtube\.com\/watch\?v=|youtu\.be\/)([\w-]{11})/);
    const vimeo = url.match(/vimeo\.com\/(\d+)/);
    const embed = yt ? `https://www.youtube-nocookie.com/embed/${yt[1]}` : vimeo ? `https://player.vimeo.com/video/${vimeo[1]}` : null;

    return (
        <div className="aspect-video overflow-hidden rounded-xl bg-black">
            {embed ? (
                <iframe
                    src={embed}
                    title={title}
                    loading="lazy"
                    className="size-full"
                    allow="accelerometer; encrypted-media; picture-in-picture"
                    allowFullScreen
                />
            ) : (
                <video src={url} controls preload="none" className="size-full" />
            )}
        </div>
    );
}
