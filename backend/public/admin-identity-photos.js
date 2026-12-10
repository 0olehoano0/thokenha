const photoDialog = document.querySelector('#identity-photo-dialog');
const dialogImage = photoDialog.querySelector('img');
const dialogCaption = photoDialog.querySelector('#identity-photo-caption');

for (const preview of document.querySelectorAll('.identity-photo-preview')) {
    preview.addEventListener('click', () => {
        const thumbnail = preview.querySelector('img');
        dialogCaption.textContent = thumbnail.alt;
        dialogImage.alt = thumbnail.alt;
        dialogImage.src = thumbnail.currentSrc || thumbnail.src;
        photoDialog.showModal();
    });
}

photoDialog.addEventListener('click', (event) => {
    if (event.target === photoDialog) photoDialog.close();
});

photoDialog.addEventListener('close', () => {
    dialogImage.removeAttribute('src');
});
