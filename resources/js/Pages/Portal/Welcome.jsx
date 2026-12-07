import { Head } from '@inertiajs/react';
import { useCallback, useState } from 'react';
import Dockyard from './Dockyard';
import YardFeed from './YardFeed';
import './fleet-landing.css';

export default function Welcome({ compact = false }) {
    const [selected, setSelected] = useState(0);
    const [events, setEvents] = useState([]);
    const pushEvent = useCallback(event => {
        setEvents(list => [{ ...event, id: event.lane + ':' + event.at }, ...list].slice(0, 5));
    }, []);

    return (
        <main className={compact ? 'fleet-landing yard-preview' : 'fleet-landing min-h-screen'}>
            <Head title="Demonstração do pátio da frota" />
            <Dockyard
                selected={selected}
                onSelect={setSelected}
                onEvent={pushEvent}
                left={<YardFeed events={events} selected={selected} onSelect={setSelected} />}
            />
        </main>
    );
}
