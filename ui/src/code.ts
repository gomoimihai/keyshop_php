import breaker from '../../src/Infrastructure/CircuitBreaker/CircuitBreaker.php?raw'
import activities from '../../src/Infrastructure/Temporal/DefaultPurchaseActivities.php?raw'
import workflow from '../../src/Infrastructure/Temporal/PurchaseWorkflow.php?raw'
import requests from '../../src/Infrastructure/Doctrine/DbalOrderRequestStore.php?raw'
import keys from '../../src/Infrastructure/Doctrine/DoctrineLicenseKeyRepository.php?raw'
import payments from '../../src/Infrastructure/Payment/HttpPaymentGateway.php?raw'
import projector from '../../src/Infrastructure/ReadModel/ReadModelProjector.php?raw'
import starter from '../../src/Infrastructure/Temporal/TemporalPurchaseStarter.php?raw'
import messenger from '../../config/packages/messenger.yaml?raw'
import cancelOrder from '../../src/Application/Command/CancelOrderHandler.php?raw'
import completeOrder from '../../src/Application/Command/CompleteOrderHandler.php?raw'
import createOrder from '../../src/Application/Command/CreateOrderHandler.php?raw'
import releaseKey from '../../src/Application/Command/ReleaseKeyHandler.php?raw'
import reserveKey from '../../src/Application/Command/ReserveKeyHandler.php?raw'
import { isStep } from './events.ts'
import type { Scene } from './scene.ts'
import type { Strategy } from './strategies.ts'

export interface Code {
  path: string
  source: string
}

const infrastructure = (name: string, source: string): Code => ({ path: `src/Infrastructure/${name}.php`, source })
const command = (name: string, source: string): Code => ({ path: `src/Application/Command/${name}Handler.php`, source })
const temporal = (name: string, source: string): Code => infrastructure(`Temporal/${name}`, source)

const STEPS = {
  createOrder: command('CreateOrder', createOrder),
  reserveKey: command('ReserveKey', reserveKey),
  completeOrder: command('CompleteOrder', completeOrder),
  releaseKey: command('ReleaseKey', releaseKey),
  cancelOrder: command('CancelOrder', cancelOrder),
  charge: temporal('DefaultPurchaseActivities', activities),
  refund: temporal('DefaultPurchaseActivities', activities),
}

/** The PHP file behind the current moment. */
export function codeFor({ current, outcome }: Scene): Code {
  if (current?.status === 'circuit_open') {
    return infrastructure('CircuitBreaker/CircuitBreaker', breaker)
  }

  return outcome === null && isStep(current?.step ?? null) && current?.type !== 'step.failed'
    ? STEPS[current?.step as keyof typeof STEPS]
    : temporal('PurchaseWorkflow', workflow)
}

/** Where each strategy is built. */
export const STRATEGY_CODE: Record<Strategy, Code> = {
  request: infrastructure('Doctrine/DbalOrderRequestStore', requests),
  durable: temporal('TemporalPurchaseStarter', starter),
  key: infrastructure('Doctrine/DoctrineLicenseKeyRepository', keys),
  payment: infrastructure('Payment/HttpPaymentGateway', payments),
  retry: temporal('PurchaseWorkflow', workflow),
  breaker: infrastructure('CircuitBreaker/CircuitBreaker', breaker),
  saga: temporal('PurchaseWorkflow', workflow),
  outbox: { path: 'config/packages/messenger.yaml', source: messenger },
  readModel: infrastructure('ReadModel/ReadModelProjector', projector),
}
