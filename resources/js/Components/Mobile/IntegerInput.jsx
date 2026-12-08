// resources/js/Components/Mobile/IntegerInput.jsx
// -----------------------------------------------------------------------------
// Input para inteiros puros — bloqueia QUALQUER separador ou caractere não-numérico.
// Usado em km/hr atuais e anteriores.
//
// Uso:
//   const [km, setKm] = useState('');
//   <IntegerInput value={km} onChange={setKm} suffix="km" />
// -----------------------------------------------------------------------------

import { useId } from 'react';
import { integerInputBlockingSeparators } from '@/utils/numberInput';
import { estiloCampoNumerico } from './Patio';

export default function IntegerInput({
    value = '',
    onChange,
    placeholder = '0',
    suffix = null,
    className = '',
    disabled = false,
    error = null,
    label = null,
    required = false,
    autoFocus = false,
    variant = 'padrao', // 'patio' nas telas já no visual Pátio
    id,
    ...rest
}) {
    const idAutomatico = useId();
    const inputId = id || idAutomatico;
    const e = estiloCampoNumerico({ variante: variant, erro: !!error, desabilitado: disabled, sufixo: !!suffix });

    const handleChange = (ev) => {
        const cleaned = integerInputBlockingSeparators(ev.target.value, String(value || ''));
        onChange?.(cleaned);
    };

    return (
        <div className="w-full">
            {label && (
                <label htmlFor={inputId} className={e.rotulo}>
                    {label}
                    {required && <span className={e.obrigatorio}>*</span>}
                </label>
            )}
            <div className="relative">
                <input
                    id={inputId}
                    type="text"
                    inputMode={"numeric"}
                    value={value}
                    onChange={handleChange}
                    placeholder={placeholder}
                    disabled={disabled}
                    autoFocus={autoFocus}
                    aria-invalid={error ? true : undefined}
                    className={`${e.entrada} ${className}`}
                    {...rest}
                />
                {suffix && <span className={e.sufixo}>{suffix}</span>}
            </div>
            {error && <p className={e.erro}>{error}</p>}
        </div>
    );
}
