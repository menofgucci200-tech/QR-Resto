// Alerte sonore des écrans serveur et cuisine (sans fichier audio).
// Les navigateurs exigent un premier geste de l'utilisateur : bouton « Activer le son ».
let audioCtx = null;

window.qrEnableSound = () => {
    audioCtx ??= new (window.AudioContext || window.webkitAudioContext)();
    audioCtx.resume();
    window.qrBeep();
    return true;
};

window.qrBeep = () => {
    if (!audioCtx) return;
    [0, 0.25].forEach((delay) => {
        const osc = audioCtx.createOscillator();
        const gain = audioCtx.createGain();
        osc.type = 'sine';
        osc.frequency.value = 880;
        gain.gain.setValueAtTime(0.25, audioCtx.currentTime + delay);
        gain.gain.exponentialRampToValueAtTime(0.001, audioCtx.currentTime + delay + 0.2);
        osc.connect(gain).connect(audioCtx.destination);
        osc.start(audioCtx.currentTime + delay);
        osc.stop(audioCtx.currentTime + delay + 0.2);
    });
    if (navigator.vibrate) navigator.vibrate([200, 100, 200]);
};

document.addEventListener('livewire:init', () => {
    Livewire.on('alert', () => window.qrBeep());
});
