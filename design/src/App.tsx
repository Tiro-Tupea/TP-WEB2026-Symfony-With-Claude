import { useEffect, useRef, useState } from 'react'
import type { MouseEventHandler, ReactNode } from 'react'

type Category = 'Woodwind' | 'Bass'
type Filter = 'All' | Category
type IconName = 'mark' | 'search' | 'bag' | 'arrow' | 'down' | 'close' | 'plus' | 'minus' | 'upRight'

const filters: { id: Filter; label: string }[] = [
  { id: 'All', label: 'All instruments' },
  { id: 'Woodwind', label: 'Woodwind instruments' },
  { id: 'Bass', label: 'Bass instruments' },
]

const products = [
  { id: 'saxophone', name: 'Alto Saxophone', category: 'Woodwind', detail: 'E♭ · Lacquered brass', price: 1240, description: 'A warm, centered voice with an easy response. A natural fit for everything from ensemble playing to a first jazz solo.' },
  { id: 'clarinet', name: 'B♭ Clarinet', category: 'Woodwind', detail: 'B♭ · Grenadilla wood', price: 860, description: 'A grenadilla body gives this clarinet a rich lower register and a clean, focused sound as you move up the range.' },
  { id: 'trumpet', name: 'Bass Trumpet', category: 'Bass', detail: 'B♭ · Lacquered brass', price: 1480, description: 'Familiar valve action with a darker, fuller sound than a standard trumpet. Its clear articulation gives low brass lines definition.' },
  { id: 'flute', name: 'Concert Flute', category: 'Woodwind', detail: 'C · Silver-plated', price: 720, description: 'A silver-plated concert flute with a clear upper register and a light touch. At home in solo repertoire and chamber music.' },
  { id: 'tuba', name: 'Rotary Bass Tuba', category: 'Bass', detail: 'BB♭ · Lacquered brass', price: 3480, description: 'A broad, grounded sound for the bottom of the ensemble. Four rotary valves offer smooth action and an extended lower range.' },
  { id: 'euphonium', name: 'Concert Euphonium', category: 'Bass', detail: 'B♭ · Lacquered brass', price: 1860, description: 'A rounded tone and fluid response make this euphonium equally suited to lyrical solos and supporting the brass section.' },
] satisfies { id: string; name: string; category: Category; detail: string; price: number; description: string }[]

type Product = (typeof products)[number]
type Panel = 'search' | 'bag' | Product | null
const currency = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD', maximumFractionDigits: 0 })
const iconPaths: Record<IconName, ReactNode> = {
  mark: <path d="M3 6.5h12.5a2.5 2.5 0 1 0-2.5-2.5M2 12h18a2 2 0 1 1-2 2M4 17.5h9.5a2 2 0 1 1-2 2" />,
  search: <><circle cx="10.75" cy="10.75" r="5.75" /><path d="m15 15 4.5 4.5" /></>,
  bag: <><path d="M5.5 8.5h13l1 12h-15l1-12Z" /><path d="M9 9V6a3 3 0 0 1 6 0v3" /></>,
  arrow: <path d="M3.5 12h16m-6-6 6 6-6 6" />,
  down: <path d="m6 9 6 6 6-6" />,
  close: <path d="m6 6 12 12M18 6 6 18" />,
  plus: <path d="M12 5v14M5 12h14" />,
  minus: <path d="M5 12h14" />,
  upRight: <path d="M6 18 18 6M8 6h10v10" />,
}

function Icon({ name, className = 'size-5' }: { name: IconName; className?: string }) {
  return <svg className={className} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">{iconPaths[name]}</svg>
}

function ProductImage({ product }: { product: Product }) {
  const [failed, setFailed] = useState(false)
  return <div className="relative grid aspect-[1.4] place-items-center overflow-hidden bg-[#e9e5db]">
    {failed ? <span className="px-4 text-center text-sm text-ink">Image unavailable · {product.name}</span> :
      <img loading="lazy" src={`/instruments/${product.id}.webp`} alt={product.name} onError={() => setFailed(true)} className="absolute inset-0 h-full w-full object-cover transition-transform duration-500 group-hover:scale-[1.035]" />}
  </div>
}

function ProductCard({ product, open }: { product: Product; open: MouseEventHandler<HTMLButtonElement> }) {
  return <article className="min-w-0">
    <button type="button" onClick={open} className="group block w-full cursor-pointer text-left">
      <ProductImage product={product} />
      <div className="flex items-start justify-between gap-2 pt-4">
        <div>
          <p className="text-sm text-muted">{product.category}</p>
          <h3 className="mt-0.5 font-display text-[1.85rem] leading-tight font-semibold">{product.name}</h3>
          <p className="mt-1 text-sm text-muted">{product.detail}</p>
        </div>
        <span className="mt-1 flex min-h-11 shrink-0 items-center gap-2 text-sm font-medium">{currency.format(product.price)} <Icon name="upRight" className="hidden size-4 text-muted sm:block" /></span>
      </div>
    </button>
  </article>
}

export default function App() {
  const [filter, setFilter] = useState<Filter>('All')
  const [sort, setSort] = useState('featured')
  const [panel, setPanel] = useState<Panel>(null)
  const [query, setQuery] = useState('')
  const [bag, setBag] = useState<Record<string, number>>({})
  const [heroFailed, setHeroFailed] = useState(false)
  const dialog = useRef<HTMLDialogElement>(null)
  const search = useRef<HTMLInputElement>(null)
  const dialogTitle = useRef<HTMLHeadingElement>(null)
  const trigger = useRef<HTMLElement | null>(null)
  const count = Object.values(bag).reduce((sum, quantity) => sum + quantity, 0)
  const subtotal = products.reduce((sum, product) => sum + product.price * (bag[product.id] ?? 0), 0)
  const visible = products.filter(product => filter === 'All' || product.category === filter)
  if (sort !== 'featured') visible.sort((a, b) => sort === 'low' ? a.price - b.price : b.price - a.price)
  const results = products.filter(product => `${product.name} ${product.category} ${product.detail}`.toLowerCase().includes(query.trim().toLowerCase()))

  useEffect(() => {
    const node = dialog.current
    if (!node) return
    if (panel !== null) {
      if (!node.open) node.showModal()
      if (panel === 'search') search.current?.focus()
      else dialogTitle.current?.focus()
    } else if (node.open) {
      node.close()
    }
  }, [panel])

  function open(next: NonNullable<Panel>, activator: HTMLElement) {
    trigger.current = activator
    if (next === 'search') setQuery('')
    setPanel(next)
  }

  function changeQuantity(id: string, delta: number) {
    setBag(previous => {
      const next = { ...previous }
      const amount = (next[id] ?? 0) + delta
      if (amount <= 0) delete next[id]
      else next[id] = amount
      return next
    })
  }

  return (
    <div id="top" className="min-h-screen">
      <header className="border-b border-line bg-paper">
        <div className="mx-auto flex min-h-[73px] max-w-[1600px] flex-wrap items-center justify-between gap-x-3 px-5 sm:px-10 lg:grid lg:grid-cols-[1fr_auto_1fr] lg:px-16">
          <a href="#top" className="inline-flex min-h-11 w-fit items-center gap-2.5" aria-label="Aperture Winds home">
            <Icon name="mark" className="size-7 text-bronze" />
            <span className="font-display text-[1.7rem] leading-none font-bold tracking-[-0.045em]">Aperture<span className="ml-[0.16em] font-medium">Winds</span></span>
          </a>
          <nav aria-label="Main navigation" className="order-last flex min-h-11 w-full items-center justify-center gap-5 border-t border-line text-sm sm:order-0 sm:w-auto sm:border-0 lg:gap-9">
            {filters.map(({ id, label }) => <a key={id} className="flex min-h-11 items-center whitespace-nowrap text-muted hover:text-ink" href="#collection" onClick={() => setFilter(id)}>{id === 'All' ? 'Collection' : label.split(' ')[0]}</a>)}
          </nav>
          <div className="flex items-center gap-0.5 sm:gap-2 lg:justify-self-end">
            <button type="button" aria-label="Search instruments" onClick={event => open('search', event.currentTarget)} className="grid size-11 cursor-pointer place-items-center hover:text-bronze"><Icon name="search" /></button>
            <button type="button" aria-label={`Open bag, ${count} ${count === 1 ? 'item' : 'items'}`} onClick={event => open('bag', event.currentTarget)} className="flex min-h-11 min-w-11 cursor-pointer items-center justify-center gap-1.5 hover:text-bronze"><Icon name="bag" /><span className="text-sm tabular-nums">{count}</span></button>
          </div>
        </div>
      </header>

      <main>
        <section aria-labelledby="hero-title" className="relative isolate overflow-hidden bg-[#22241f] text-[#f9f5eb]">
          <div className="absolute inset-0 -z-10 hidden bg-[#211a13] md:block md:left-[45%]">
            {!heroFailed && <img src="/instruments/hero.webp" alt="" onError={() => setHeroFailed(true)} className="h-full w-full object-cover object-[center_48%]" />}
            <div className="absolute inset-0 bg-linear-to-r from-[#22241f] via-transparent to-transparent" />
          </div>
          <div className="relative mx-auto flex max-w-[1600px] flex-col md:min-h-[442px] md:flex-row md:items-center md:px-10 lg:px-16">
            <div className="px-5 pt-11 pb-10 sm:px-10 md:w-[50%] md:px-0 md:py-12">
              <p className="flex items-center gap-3 text-sm font-medium tracking-[0.15em] text-[#d8bd88] uppercase"><span className="h-px w-6 shrink-0 bg-current" /> The wind instrument shop</p>
              <h1 id="hero-title" className="mt-5 font-display text-[clamp(4rem,6.3vw,6.5rem)] leading-[0.83] font-medium tracking-[-0.06em]">The art of<br /><em className="font-medium text-[#e3cda1]">wind.</em></h1>
              <p className="mt-6 max-w-[340px] text-[15px] leading-relaxed text-[#e5dfd3]">A considered collection of woodwind and bass instruments, for the way you play.</p>
              <a href="#collection" onClick={() => setFilter('All')} className="mt-7 inline-flex min-h-12 items-center gap-6 bg-[#f1e6d0] px-5 text-sm font-semibold text-[#25241f] transition-colors hover:bg-white">Explore instruments <Icon name="arrow" className="size-[18px]" /></a>
            </div>
            <figure className="relative min-h-[210px] flex-1 bg-[#211a13] md:static md:min-h-0 md:bg-transparent">
              {!heroFailed && <img src="/instruments/hero.webp" alt="" onError={() => setHeroFailed(true)} className="absolute inset-0 h-full w-full object-cover object-[center_47%] md:hidden" />}
              <figcaption className="absolute right-5 bottom-5 flex items-center gap-2.5 bg-[#211a13]/85 px-3 py-2 text-xs font-medium tracking-[0.13em] text-[#f1e6d0] uppercase md:right-10 md:bottom-6 lg:right-16"><span className="size-1.5 rounded-full bg-[#d8bd88]" /> {heroFailed ? 'Aperture Winds' : 'In focus · The saxophone'}</figcaption>
            </figure>
          </div>
        </section>

        <section id="collection" aria-labelledby="collection-title" className="mx-auto max-w-[1600px] scroll-mt-5 px-5 pt-11 pb-20 sm:px-10 lg:px-16 lg:pt-13">
          <div className="mb-6 flex flex-wrap items-end justify-between gap-x-8 gap-y-2">
            <div>
              <p className="text-sm font-semibold tracking-[0.16em] text-bronze uppercase">The catalogue</p>
              <h2 id="collection-title" className="mt-1 font-display text-[clamp(2.55rem,4.3vw,4.25rem)] leading-[1.02] font-semibold tracking-[-0.048em]">Explore the collection</h2>
            </div>
            <p className="max-w-[32ch] text-sm leading-relaxed text-muted sm:pb-1.5 lg:text-right">From the clear voice of a flute to the depth of low brass.</p>
          </div>

          <div className="flex flex-wrap items-center justify-between gap-x-5 gap-y-1 border-y border-line py-2">
            <div role="group" aria-label="Filter by instrument type" className="flex flex-wrap gap-1.5">
              {filters.map(({ id, label }) => <button key={id} type="button" aria-pressed={filter === id} onClick={() => setFilter(id)} className={`min-h-11 cursor-pointer px-3 text-sm font-medium transition-colors sm:px-4 ${filter === id ? 'bg-[#252720] text-white' : 'text-muted hover:bg-[#eae5d9] hover:text-ink'}`}>{label}</button>)}
            </div>
            <div className="flex flex-wrap items-center gap-x-4 gap-y-1">
              <span role="status" className="text-sm text-muted">{visible.length} instruments</span>
              <label className="relative flex min-h-11 items-center">
                <span className="sr-only">Sort instruments</span>
                <select value={sort} onChange={event => setSort(event.target.value)} className="min-h-11 cursor-pointer appearance-none bg-transparent pr-6 pl-2 text-sm text-ink">
                  <option value="featured">Featured</option>
                  <option value="low">Price: low to high</option>
                  <option value="high">Price: high to low</option>
                </select>
                <Icon name="down" className="pointer-events-none absolute right-0.5 size-4" />
              </label>
            </div>
          </div>

          <div className="mt-6 grid grid-cols-1 gap-x-5 gap-y-9 sm:grid-cols-2 lg:grid-cols-3">
            {visible.map(product => <ProductCard key={product.id} product={product} open={event => open(product, event.currentTarget)} />)}
          </div>
        </section>
      </main>

      <footer className="border-t border-line px-5 sm:px-10 lg:px-16">
        <div className="mx-auto flex max-w-[1472px] flex-wrap items-center justify-between gap-x-10 gap-y-2 py-6">
          <div className="flex items-center gap-2.5"><Icon name="mark" className="size-6 text-bronze" /><span className="font-display text-2xl font-semibold">Aperture Winds</span></div>
          <a href="#top" className="flex min-h-11 items-center gap-2 text-sm text-muted hover:text-ink">Back to top <Icon name="upRight" className="size-4" /></a>
        </div>
      </footer>

      <dialog ref={dialog} onClose={() => { setPanel(null); trigger.current?.focus() }} onClick={event => { if (event.target === event.currentTarget) setPanel(null) }} aria-labelledby="panel-title" className="m-auto max-h-[calc(100dvh-2rem)] w-[92%] max-w-[35rem] overflow-y-auto bg-paper p-0 text-ink shadow-2xl backdrop:bg-black/55">
        {panel !== null && <div className="p-5 sm:p-7">
          <div className="mb-5 flex items-start justify-between gap-3">
            <h2 tabIndex={-1} ref={dialogTitle} id="panel-title" className="font-display text-4xl font-semibold tracking-tight">{panel === 'search' ? 'Find an instrument' : panel === 'bag' ? 'Your bag' : panel.name}</h2>
            <button type="button" aria-label="Close dialog" onClick={() => setPanel(null)} className="grid size-11 shrink-0 cursor-pointer place-items-center border border-line hover:bg-[#eae5d9]"><Icon name="close" /></button>
          </div>
          {panel === 'search' ? <>
            <input ref={search} type="search" value={query} onChange={event => setQuery(event.target.value)} aria-label="Search the catalogue" placeholder="Try clarinet or woodwind" className="min-h-12 w-full border border-line bg-white px-3 text-base placeholder:text-muted" />
            <ul className="mt-4 divide-y divide-line">
              {results.map(product => <li key={product.id}><button type="button" onClick={() => setPanel(product)} className="flex min-h-12 w-full cursor-pointer items-center justify-between gap-3 text-left text-sm hover:text-bronze"><span>{product.name}</span><span className="shrink-0">{currency.format(product.price)}</span></button></li>)}
            </ul>
            {!results.length && <p role="status" className="mt-4 text-sm text-muted">No instruments match that search.</p>}
          </> : panel === 'bag' ? <>
            {count === 0 ? <p className="text-sm text-muted">Your bag is empty.</p> : <>
              <ul className="divide-y divide-line border-y border-line">
                {products.filter(product => bag[product.id]).map(product => <li key={product.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                  <div><p className="font-semibold">{product.name}</p><p className="text-sm text-muted">{currency.format(product.price)} each</p></div>
                  <div className="flex items-center gap-2">
                    <button type="button" aria-label={`Remove one ${product.name}`} onClick={() => changeQuantity(product.id, -1)} className="grid size-11 cursor-pointer place-items-center border border-line hover:bg-[#eae5d9]"><Icon name="minus" className="size-4" /></button>
                    <span className="min-w-4 text-center text-sm tabular-nums">{bag[product.id]}</span>
                    <button type="button" aria-label={`Add one ${product.name}`} onClick={() => changeQuantity(product.id, 1)} className="grid size-11 cursor-pointer place-items-center border border-line hover:bg-[#eae5d9]"><Icon name="plus" className="size-4" /></button>
                  </div>
                </li>)}
              </ul>
              <p className="mt-5 flex justify-between gap-4 font-semibold"><span>Subtotal</span><span>{currency.format(subtotal)}</span></p>
            </>}
            <p className="mt-4 text-sm text-muted">This is a demo bag. Items are kept only while this page is open, and checkout is not available.</p>
          </> : <>
            <ProductImage key={panel.id} product={panel} />
            <p className="mt-4 text-sm font-semibold text-bronze">{panel.category} · {panel.detail}</p>
            <p className="mt-2 leading-relaxed text-muted">{panel.description}</p>
            <div className="mt-5 flex flex-wrap items-center justify-between gap-3">
              <p className="text-xl font-semibold">{currency.format(panel.price)}</p>
              <button type="button" onClick={() => { changeQuantity(panel.id, 1); setPanel('bag') }} className="inline-flex min-h-12 cursor-pointer items-center gap-3 bg-[#252720] px-5 text-sm font-semibold text-white hover:bg-[#404336]">Add to bag <Icon name="bag" /></button>
            </div>
          </>}
        </div>}
      </dialog>
    </div>
  )
}
