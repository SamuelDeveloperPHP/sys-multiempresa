// resources/js/Components/Mobile/DecimalInput.jsx
// -----------------------------------------------------------------------------
// Input para números decimais com 1 casa (típico de litros: "123,7").
// Digitação contínua tratada como décimos: "1237" → "123,7".
//
// Uso:
//   const [litros, setLitros] = useState('');
//   <DecimalInput value={litros} onChange={setLitros} suffix="L" />
// -----------------------------------------------------------------------------

import { useId } from 'react';
import { decimalMask } from '@/utils/numberInput';
import { estiloCampoNumerico } from './Patio';

export default function DecimalInput({
    value = '',
    onChange,
    placeholder = '0,0',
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
        const masked = decimalMask(ev.target.value);
        onChange?.(masked);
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
