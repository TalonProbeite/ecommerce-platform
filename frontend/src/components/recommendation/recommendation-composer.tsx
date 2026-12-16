import { ArrowUp, Loader2 } from 'lucide-react'
import { useState, type FormEvent, type KeyboardEvent } from 'react'
import { Button } from '@/components/ui/button'
import { Textarea } from '@/components/ui/textarea'

const MAX_MESSAGE_LENGTH = 500

export function RecommendationComposer({
  disabled,
  pending,
  onSend,
}: {
  disabled: boolean
  pending: boolean
  onSend: (message: string) => void
}) {
  const [value, setValue] = useState('')
  const trimmed = value.trim()
  const blocked = disabled || pending

  function submit() {
    if (!trimmed || blocked) return
    onSend(trimmed)
    setValue('')
  }

  function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    submit()
  }

  function handleKeyDown(event: KeyboardEvent<HTMLTextAreaElement>) {
    if (event.key !== 'Enter' || event.shiftKey || event.nativeEvent.isComposing) return
    event.preventDefault()
    submit()
  }

  return (
    <form onSubmit={handleSubmit} className="border-t bg-card p-3 sm:p-4" aria-busy={pending}>
      <div className="rounded-2xl border bg-background p-2 shadow-sm focus-within:border-ring focus-within:ring-3 focus-within:ring-ring/20">
        <label htmlFor="ai-finder-message" className="sr-only">Describe the equipment you need</label>
        <Textarea
          id="ai-finder-message"
          value={value}
          onChange={(event) => setValue(event.target.value.slice(0, MAX_MESSAGE_LENGTH))}
          onKeyDown={handleKeyDown}
          placeholder={disabled ? 'Choose a store to start chatting...' : 'Tell us what you need, where and for how long...'}
          maxLength={MAX_MESSAGE_LENGTH}
          rows={2}
          disabled={blocked}
          className="min-h-12 resize-none border-0 bg-transparent px-2 py-1.5 text-sm shadow-none focus-visible:ring-0"
        />
        <div className="flex items-center justify-between gap-3 px-1 pb-1">
          <p className="text-[11px] text-muted-foreground">
            Enter to send · Shift + Enter for a new line
            {value.length > 450 ? <span className="ml-2 font-semibold text-warning">{value.length}/500</span> : null}
          </p>
          <Button
            type="submit"
            size="icon"
            className="size-9 rounded-full"
            disabled={!trimmed || blocked}
            aria-label={pending ? 'Waiting for a recommendation' : 'Send message'}
          >
            {pending ? <Loader2 className="size-4 animate-spin" aria-hidden="true" /> : <ArrowUp className="size-4" aria-hidden="true" />}
          </Button>
        </div>
      </div>
      <p className="mt-2 px-1 text-center text-[11px] text-muted-foreground">
        AI can make mistakes. Check price and availability on the item page before booking.
      </p>
    </form>
  )
}
