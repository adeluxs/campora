const highlights = [
  { title: "Discover", description: "Find videos, creators and campus conversations." },
  { title: "Create", description: "Share your talent, ideas and everyday moments." },
  { title: "Connect", description: "Explore university communities and campus culture." },
];

export default function HomePage() {
  return (
    <main className="shell">
      <nav className="nav">
        <a className="wordmark" href="/" aria-label="Campora home">campora<span>.</span></a>
        <span className="nav-note">The social home of campus culture</span>
      </nav>

      <section className="hero">
        <p className="eyebrow">NIGERIA FIRST. AFRICA NEXT.</p>
        <h1>Where campus<br /><em>comes alive.</em></h1>
        <p className="intro">
          Discover the people, stories, sounds and creativity shaping campus life.
          Your campus has a voice. This is where it gets heard.
        </p>
        <div className="actions">
          <a className="primary" href="#about">Explore Campora</a>
          <a className="secondary" href="#about">What is Campora?</a>
        </div>
        <div className="orb orb-one" aria-hidden="true" />
        <div className="orb orb-two" aria-hidden="true" />
      </section>

      <section className="features" id="about" aria-label="Campora experience">
        {highlights.map((item, index) => (
          <article className="feature" key={item.title}>
            <span className="number">0{index + 1}</span>
            <h2>{item.title}</h2>
            <p>{item.description}</p>
          </article>
        ))}
      </section>
      <footer>© {new Date().getFullYear()} Campora. Where campus comes alive.</footer>
    </main>
  );
}
