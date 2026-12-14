(() => {
    if (document.getElementById('frontend')?.textContent !== 'Frontend JavaScript ready') return 'failed';
    const count = Number(document.querySelector('main p:last-child').textContent.split(': ')[1]);
    const saved = document.querySelector('main p:nth-last-child(2)').textContent;
    if (count === 2 && saved === 'Saved: second') return 'passed';
    if (!(count === 0 && saved === 'Saved: none') && !(count === 1 && saved === 'Saved: first')) return 'failed';
    document.querySelector('#message').value = count ? 'second' : 'first';
    setTimeout(() => document.querySelector('form').requestSubmit(), 50);
    return 'submitted';
})()
