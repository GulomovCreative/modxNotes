<script lang="ts">
  import { untrack } from 'svelte'
  import { locale, parseDate } from './lib/date'
  import { _, config, request, type Note as NoteData } from './lib/modx'
  import Note from './lib/Note.svelte'

  const limit = 12
  const language = locale(config.language)
  const skew = Date.now() - (parseDate(config.now)?.getTime() ?? Date.now())

  let notes = $state<NoteData[]>([])
  let total = $state(0)
  // Notes of the server in the list: where the next page starts
  let offset = $state(0)
  let loaded = $state(false)
  let loading = $state(false)
  let now = $state(Date.now())
  let dragged: NoteData | null = null
  let drafts = 0
  let sentinel: HTMLElement

  // "+" adds to the end of the list, so it waits until the whole list is here
  const done = $derived(loaded && offset >= total)

  let observer: IntersectionObserver | undefined

  async function load() {
    loading = true
    const response = await request<NoteData>('mgr/item/getlist', { start: offset, limit })
    loading = false
    if (!response) {
      return
    }
    const results = response.results ?? []
    // description may be NULL in the table: as null it would be saved back as the text "null"
    notes.push(...results.map(note => ({ ...note, description: note.description ?? '', key: `n${note.id}` })))
    offset += results.length
    total = Number(response.total)
    loaded = true
    // The sentinel may still be in view: observing it again reports it
    if (observer) {
      observer.unobserve(sentinel)
      observer.observe(sentinel)
    }
  }

  $effect(() => {
    observer = new IntersectionObserver(entries => {
      if (entries[0].isIntersecting && !untrack(() => loading || done)) {
        load()
      }
    }, { rootMargin: '400px' })
    observer.observe(sentinel)
    const tick = setInterval(() => now = Date.now(), 60_000)

    return () => {
      observer?.disconnect()
      clearInterval(tick)
    }
  })

  function add() {
    notes.push({ key: `d${++drafts}`, id: 0, name: '', description: '', color: '', active: true, user_id: 0, user: null, created_at: '' })
  }

  function remove(note: NoteData) {
    notes.splice(notes.indexOf(note), 1)
    if (note.id) {
      offset--
      total--
    }
  }

  async function sort(target: NoteData) {
    const source = dragged
    dragged = null
    if (!source || source === target || !target.id) {
      return
    }
    if (await request('mgr/item/sort', { source: source.id, target: target.id })) {
      // The server puts the note in the place of the target and shifts the ones between
      const to = notes.indexOf(target)
      notes.splice(notes.indexOf(source), 1)
      notes.splice(to, 0, source)
    }
  }
</script>

<h2 class="modxnotes__title">{_('modxnotes')}</h2>
<div class="modxnotes__grid" aria-busy={loading}>
  {#each notes as note, i (note.key)}
    <Note
      bind:note={notes[i]}
      {now}
      {skew}
      {language}
      oncreate={() => { offset++; total++ }}
      onremove={() => remove(note)}
      ondragstart={() => dragged = note}
      ondrop={() => sort(note)}
    />
  {/each}
  {#if config.permissions.save && done && notes.every(note => note.id)}
    <button type="button" class="modxnotes__add" title={_('modxnotes_item_create')} aria-label={_('modxnotes_item_create')} onclick={add}>+</button>
  {/if}
</div>
<div bind:this={sentinel}></div>
