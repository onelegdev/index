{{-- Styles rendered Markdown with utilities only, so it needs no typography plugin. --}}
<div {{ $attributes->class([
    'text-[0.9375rem] leading-7 text-zinc-700 dark:text-zinc-300',
    '[&_h1]:mt-0 [&_h1]:mb-6 [&_h1]:text-3xl [&_h1]:font-bold [&_h1]:tracking-tight [&_h1]:text-zinc-950 dark:[&_h1]:text-white',
    '[&_h2]:mt-12 [&_h2]:mb-4 [&_h2]:scroll-mt-20 [&_h2]:text-xl [&_h2]:font-semibold [&_h2]:tracking-tight [&_h2]:text-zinc-950 dark:[&_h2]:text-white',
    '[&_h3]:mt-8 [&_h3]:mb-3 [&_h3]:scroll-mt-20 [&_h3]:text-base [&_h3]:font-semibold [&_h3]:text-zinc-950 dark:[&_h3]:text-white',
    '[&_h4]:mt-6 [&_h4]:mb-2 [&_h4]:scroll-mt-20 [&_h4]:font-semibold [&_h4]:text-zinc-950 dark:[&_h4]:text-white',
    '[&_p]:my-4 [&_strong]:font-semibold [&_strong]:text-zinc-950 dark:[&_strong]:text-white',
    '[&_a]:font-medium [&_a]:text-indigo-600 [&_a]:underline [&_a]:decoration-indigo-600/30 [&_a]:underline-offset-2 [&_a:hover]:decoration-indigo-600 dark:[&_a]:text-indigo-400 dark:[&_a]:decoration-indigo-400/30',
    '[&_a.rubric-anchor]:ml-2 [&_a.rubric-anchor]:font-normal [&_a.rubric-anchor]:text-zinc-300 [&_a.rubric-anchor]:no-underline [&_a.rubric-anchor]:opacity-0 [&_:hover>a.rubric-anchor]:opacity-100 [&_a.rubric-anchor:focus]:opacity-100 dark:[&_a.rubric-anchor]:text-zinc-600',
    '[&_ul]:my-4 [&_ul]:list-disc [&_ul]:pl-6 [&_ol]:my-4 [&_ol]:list-decimal [&_ol]:pl-6 [&_li]:my-1 [&_li]:pl-1 [&_li::marker]:text-zinc-400',
    '[&_blockquote]:my-6 [&_blockquote]:border-l-2 [&_blockquote]:border-zinc-300 [&_blockquote]:pl-4 [&_blockquote]:text-zinc-600 dark:[&_blockquote]:border-zinc-700 dark:[&_blockquote]:text-zinc-400',
    '[&_hr]:my-10 [&_hr]:border-zinc-200 dark:[&_hr]:border-zinc-800',
    '[&_table]:my-6 [&_table]:w-full [&_table]:text-left [&_table]:text-sm',
    '[&_th]:border-b [&_th]:border-zinc-300 [&_th]:py-2 [&_th]:pr-4 [&_th]:font-semibold [&_th]:text-zinc-950 dark:[&_th]:border-zinc-700 dark:[&_th]:text-white',
    '[&_td]:border-b [&_td]:border-zinc-200 [&_td]:py-2 [&_td]:pr-4 [&_td]:align-top dark:[&_td]:border-zinc-800',
    '[&_:not(pre)>code]:rounded [&_:not(pre)>code]:bg-zinc-100 [&_:not(pre)>code]:px-1.5 [&_:not(pre)>code]:py-0.5 [&_:not(pre)>code]:text-[0.85em] [&_:not(pre)>code]:font-medium [&_:not(pre)>code]:text-zinc-900 dark:[&_:not(pre)>code]:bg-zinc-800 dark:[&_:not(pre)>code]:text-zinc-100',
    '[&_img]:my-6 [&_img]:rounded-lg',
]) }}>
    {{ $slot }}
</div>
