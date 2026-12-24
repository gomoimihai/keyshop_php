import { useRef } from 'react'
import type { Code } from './code.ts'
import { Glyph } from './Glyph.tsx'

export function CodeButton({ code }: { code: Code }) {
  const dialog = useRef<HTMLDialogElement>(null)

  return (
    <>
      <button className="button" onClick={() => dialog.current?.showModal()}>
        <Glyph name="code" className="text-dim" />
        <span className="sr-only">Show code: </span>
        <span className="font-mono text-[13px] font-medium">{code.path.split('/').at(-1)}</span>
      </button>
      <dialog
        ref={dialog}
        aria-label={code.path}
        className="m-auto max-h-[86vh] w-[min(960px,94vw)] overflow-auto rounded-xl bg-raise text-ink shadow-2xl shadow-black/60 backdrop:bg-ground/80"
      >
        <form method="dialog" className="sticky top-0 flex items-center justify-between gap-4 bg-lift py-2.5 pr-3 pl-5">
          <code className="font-mono text-sm break-all">{code.path}</code>
          <button className="button bg-line!">Close</button>
        </form>
        <pre className="overflow-x-auto p-5 font-mono text-[13px] leading-relaxed">
          <Highlighted source={code.source} />
        </pre>
      </dialog>
    </>
  )
}

/** Comments, strings, variables, keywords. Enough to read by, without a highlighting library. */
const TOKENS =
  /(\/\*[\s\S]*?\*\/|\/\/[^\n]*|(?<=^|\s)#(?!\[)[^\n]*)|('(?:[^'\\]|\\.)*'|"(?:[^"\\]|\\.)*")|(\$\w+)|\b(abstract|as|array|bool|catch|class|const|declare|do|else|enum|extends|final|finally|fn|for|foreach|function|if|implements|int|interface|match|namespace|new|null|private|public|readonly|return|self|static|string|throw|true|false|try|use|void|while|yield)\b/gm
const COLORS = ['text-dim', 'text-retry', 'text-ink', 'text-go']

function Highlighted({ source }: { source: string }) {
  const parts = []
  let end = 0
  for (const match of source.matchAll(TOKENS)) {
    parts.push(source.slice(end, match.index))
    parts.push(
      <span key={match.index} className={COLORS[(match.slice(1) as (string | undefined)[]).findIndex((group) => group !== undefined)]}>
        {match[0]}
      </span>,
    )
    end = match.index + match[0].length
  }

  return (
    <code className="text-ink/85">
      {parts}
      {source.slice(end)}
    </code>
  )
}
