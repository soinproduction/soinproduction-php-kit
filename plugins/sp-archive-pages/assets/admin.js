(() => {
	const table = document.querySelector('.sp-cpt-archives__table');
	if (!table) return;

	for (const row of table.tBodies[0].rows) {
		const page = row.querySelector('[data-archive-page]');
		const taxonomy = row.querySelector('[data-url-taxonomy]');
		const pattern = row.querySelector('output');

		function updatePattern() {
			const selectedPage = page.selectedOptions[0];
			const selectedTaxonomy = taxonomy.selectedOptions[0];
			page.title = selectedPage?.textContent.trim() || '';
			taxonomy.title = selectedTaxonomy?.title || selectedTaxonomy?.textContent.trim() || '';
			const base = selectedPage?.dataset.path;
			const term = selectedTaxonomy?.hasAttribute('data-term');
			pattern.textContent = base
				? '/' + base + (term ? '/{term}' : '') + '/{slug}' + table.dataset.suffix
				: 'WordPress default';
		}

		page.addEventListener('change', updatePattern);
		taxonomy.addEventListener('change', updatePattern);
		updatePattern();
	}

	table.classList.add('has-patterns');
})();
