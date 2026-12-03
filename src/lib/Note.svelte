<script lang="ts">
  import { formatDate, parseDate } from './date'
  import { _, config, request, type Note } from './modx'

  interface Props {
    note: Note
    /** Browser clock, ticks every minute for the relative dates */
    now: number
    /** See parseDate() */
    skew: number
    language?: string
    oncreate: () => void
    onremove: () => void
    ondragstart: () => void
    ondrop: () => void
  }

  let { note = $bindable(), now, skew, language, oncreate, onremove, ondragstart, ondrop }: Props = $props()

  const can = config.permissions
  let editing = $state(false)
  let timer: ReturnType<typeof setTimeout> | undefined
  // One request at a time: a new note gets its id before the next save
  let queue = Promise.resolve()
  // Removed from the page: the saves still in the queue are dropped, a create in flight is undone
  let removed = false

  const created = $derived(parseDate(note.created_at, skew))
  const date = $derived(created && formatDate(created, now, language))
  const user = $derived(note.user ? note.user[0].toUpperCase() + note.user.slice(1) : '')

  function changed() {
    clearTimeout(timer)
    timer = setTimeout(save, 1000)
  }

  function save() {
    clearTimeout(timer)
    timer = undefined
    // The bound prop is gone once the card is removed, the note object stays
    const item = note
    queue = queue.then(async () => {
      if (removed) {
        return
      }
      const params = { name: item.name, description: item.description }
      if (item.id) {
        await request('mgr/item/update', { id: item.id, ...params })
        return
      }
      if (!item.name.trim() && !item.description.trim()) {
        return
      }
      const response = await request<Note>('mgr/item/create', params)
      if (response?.object) {
        const { id, created_at, user_id, active } = response.object
        Object.assign(item, { id, created_at, user_id, active, user: config.username })
        if (removed) {
          // Without modxnotes_remove the server refuses: the note stays and shows after a reload
          if (can.remove) {
            await request('mgr/item/remove', { id })
          }
        } else {
          oncreate()
        }
      }
    })
  }

  function blur(event: FocusEvent & { currentTarget: HTMLElement }) {
    if (event.currentTarget.contains(event.relatedTarget as Node | null)) {
      return
    }
    editing = false
    if (timer) {
      save()
    }
  }

  async function toggle() {
    // Taken before the request: a second click before the answer asks for the same state, not the opposite one
    const active = !note.active
    if (await request(active ? 'mgr/item/enable' : 'mgr/item/disable', { id: note.id })) {
      note.active = active
    }
  }

  async function paint(color: string) {
    if (color !== note.color && await request('mgr/item/changecolor', { id: note.id, color })) {
      note.color = color
    }
  }

  async function remove() {
    if (note.id && !confirm(_('modxnotes_item_remove_confirm'))) {
      return
    }
    // A pending save must not reach the server after the note is gone
    const pending = !!timer
    clearTimeout(timer)
    timer = undefined
    if (!note.id) {
      removed = true
      onremove()
      return
    }
    // In the queue: a save already waiting there goes out before the note is removed, not after
    const id = note.id
    queue = queue.then(async () => {
      removed = !!await request('mgr/item/remove', { id })
    })
    await queue
    if (removed) {
      onremove()
    } else if (pending) {
      save()
    }
  }

  // Marks a drag of a card, so a drag of text from a field neither moves notes nor gets stopped by them
  const type = 'application/x-modxnotes'

  function dragstart(event: DragEvent) {
    if (event.target !== event.currentTarget) {
      return
    }
    event.dataTransfer?.setData(type, String(note.id))
    ondragstart()
  }

  function drop(event: DragEvent) {
    if (event.dataTransfer?.types.includes(type)) {
      event.preventDefault()
      if (event.type === 'drop') {
        ondrop()
      }
    }
  }
</script>

<article
  class="note"
  class:note--disabled={!note.active}
  class:note--editing={editing}
  style:--note-bg="var(--mn-{note.color || 'white'})"
  draggable={can.save && !!note.id && !editing}
  ondragstart={dragstart}
  ondragover={drop}
  ondrop={drop}
  onfocusin={event => editing = event.target instanceof HTMLInputElement || event.target instanceof HTMLTextAreaElement}
  onfocusout={blur}
>
  {#if note.id ? can.remove : can.save}
    <button type="button" class="note__remove" title={_('modxnotes_item_remove')} aria-label={_('modxnotes_item_remove')} onclick={remove}>×</button>
  {/if}
  <input
    class="note__name"
    bind:value={note.name}
    oninput={changed}
    readonly={!can.save}
    placeholder={_('modxnotes_item_name_placeholder')}
    aria-label={_('modxnotes_item_name')}
    {@attach el => { if (!note.id) el.focus() }}
  />
  <textarea
    class="note__text"
    bind:value={note.description}
    oninput={changed}
    readonly={!can.save}
    placeholder={_('modxnotes_item_description_placeholder')}
    aria-label={_('modxnotes_item_description')}
  ></textarea>
  {#if note.id}
    {#if can.save}
      <div class="note__toolbar">
        <button
          type="button"
          class="note__active"
          aria-pressed={note.active}
          title={_(note.active ? 'modxnotes_item_disable' : 'modxnotes_item_enable')}
          aria-label={_(note.active ? 'modxnotes_item_disable' : 'modxnotes_item_enable')}
          onclick={toggle}
        >
          <svg viewBox="0 0 20 20" width="20" height="20" aria-hidden="true">
            <circle cx="10" cy="10" r="8.5" fill="none" stroke="currentColor" stroke-width="1.5" />
            {#if note.active}<path d="M6 10.5l2.5 2.5 5.5-6" fill="none" stroke="currentColor" stroke-width="1.8" />{/if}
          </svg>
        </button>
        <div class="note__colors">
          {#each config.colors as color (color)}
            <button
              type="button"
              class="note__color"
              aria-pressed={note.color === color}
              style:background="var(--mn-{color || 'white'})"
              title={_('modxnotes_item_color_' + (color || 'white'))}
              aria-label={_('modxnotes_item_color_' + (color || 'white'))}
              onclick={() => paint(color)}
            ></button>
          {/each}
        </div>
      </div>
    {/if}
    <footer class="note__info">
      {#if note.user}
        <a
          href="{config.managerUrl}?a=security/user/update&id={note.user_id}"
          target="_blank"
          title={_('modxnotes_item_to_user').replace('{0}', user)}
        >{user}</a>
      {/if}
      {#if date}
        <time datetime={note.created_at} title="{_('modxnotes_item_created_at')}: {date.title}">{date.text}</time>
      {/if}
    </footer>
  {/if}
</article>

<style>
  .note {
    position: relative;
    display: flex;
    flex-direction: column;
    gap: 12px;
    box-sizing: border-box;
    height: 400px;
    padding: 1.75rem;
    border: 1px solid var(--mn-line);
    border-radius: 1rem;
    background: var(--note-bg);
    color: var(--mn-ink);
    font-size: 16px;
    transition: box-shadow .2s ease, opacity .2s ease;
  }

  .note[draggable='true'] {
    cursor: grab;
  }

  .note:hover {
    box-shadow: var(--mn-shadow);
  }

  .note--disabled:not(.note--editing) {
    opacity: .5;
  }

  .note--disabled:not(.note--editing) :is(.note__name, .note__text) {
    text-decoration: line-through;
  }

  /* .note before them outweighs the field styles of the manager. No type="text" on the title: the dark theme
     of MODX 3 paints input[type=text] with !important */
  .note .note__name,
  .note .note__text {
    box-sizing: border-box;
    width: 100%;
    margin: 0;
    padding: 0;
    border: none;
    outline: none;
    background: none;
    box-shadow: none;
    color: inherit;
    font-family: inherit;
  }

  .note__name {
    height: auto;
    font-size: 1.75rem;
    line-height: 1.3;
  }

  .note__text {
    flex: 1;
    min-height: 0;
    resize: none;
    font-size: 1.25rem;
    font-weight: 500;
    line-height: 1.4;
  }

  .note__name::placeholder,
  .note__text::placeholder {
    color: var(--mn-mute);
  }

  .note__remove,
  .note__active,
  .note__color {
    margin: 0;
    padding: 0;
    border: none;
    background: none;
    cursor: pointer;
  }

  .note__remove {
    position: absolute;
    top: 10px;
    right: 10px;
    width: 24px;
    height: 24px;
    border-radius: 50%;
    color: var(--mn-mute);
    font-size: 18px;
    line-height: 24px;
  }

  .note__remove:hover {
    background: var(--mn-danger);
    color: #fff;
  }

  .note__toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
  }

  .note__active {
    display: flex;
    color: var(--mn-mute);
  }

  .note__active:hover {
    color: var(--mn-ink);
  }

  .note__colors {
    display: flex;
    gap: .5rem;
  }

  .note__color {
    width: 20px;
    height: 20px;
    border: 1px solid var(--mn-line);
    border-radius: 50%;
  }

  .note__color[aria-pressed='true'] {
    box-shadow: inset 0 0 0 2px var(--note-bg), 0 0 0 1px var(--mn-ink);
  }

  /* The controls show on hover, as before, and while the card has focus */
  .note__remove,
  .note__toolbar {
    opacity: 0;
    transition: opacity .2s ease;
  }

  .note:hover :is(.note__remove, .note__toolbar),
  .note:focus-within :is(.note__remove, .note__toolbar) {
    opacity: 1;
  }

  .note__info {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    color: var(--mn-mute);
    font-size: .75em;
  }

  .note__info a {
    color: inherit;
    text-decoration: none;
  }

  .note__info a:hover {
    text-decoration: underline;
  }
</style>
