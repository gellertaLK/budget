import { ArrowUp } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { showsBackToTop } from '@/lib/back-to-top';

const LABEL = 'Vissza a lap tetejére';

export function BackToTop() {
    const [visible, setVisible] = useState(false);

    useEffect(() => {
        const update = () =>
            setVisible(showsBackToTop(window.scrollY, window.innerHeight));

        update();
        window.addEventListener('scroll', update, { passive: true });
        window.addEventListener('resize', update);

        return () => {
            window.removeEventListener('scroll', update);
            window.removeEventListener('resize', update);
        };
    }, []);

    if (!visible) {
        return null;
    }

    const toTop = () => {
        const reduced = window.matchMedia(
            '(prefers-reduced-motion: reduce)',
        ).matches;

        window.scrollTo({ top: 0, behavior: reduced ? 'auto' : 'smooth' });
    };

    return (
        <Button
            type="button"
            size="icon"
            aria-label={LABEL}
            title={LABEL}
            onClick={toTop}
            className="fixed right-4 bottom-[calc(1rem+env(safe-area-inset-bottom))] z-40 rounded-full shadow-lg"
        >
            <ArrowUp />
        </Button>
    );
}
