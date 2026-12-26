// Une photo hebergee ailleurs peut disparaitre ou etre bloquee : on montre alors un plat de la maison.
document.addEventListener('error', function (event) {
    var image = event.target;
    if (image.tagName !== 'IMG' || image.dataset.secours) return;
    image.dataset.secours = '1';
    image.src = '/assets/img/maquettes/ThieboudienneRouge.jpg';
}, true);
